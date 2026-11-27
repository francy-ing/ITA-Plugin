<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Ordini WooCommerce delle conferme a pagamento.
 *
 * Un ordine per ogni blocco di prodotti confermati con importo maggiore di zero. Finché l'ordine non è
 * pagato i prodotti restano "in attesa di pagamento" e il totale versato non cambia; quando WooCommerce
 * lo segna come pagato (carta con Stripe, oppure il gestore che registra il bonifico) i prodotti passano a
 * "confermato" e il totale versato sale. Un solo ordine aperto per azienda alla volta: così ogni nuovo
 * calcolo parte da un totale versato certo.
 */
final class Orders {

	public const META_ENTRIES    = '_ita_entry_ids';
	public const META_QUOTE      = '_ita_quote';
	public const META_PAID_AFTER = '_ita_paid_after_cents';
	public const META_APPLIED    = '_ita_applied';
	public const USER_OPEN_ORDER = 'ita_open_order';

	/** Stati in cui l'ordine è ancora da pagare. */
	private const UNPAID = array( 'pending', 'on-hold', 'failed' );

	public static function init(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( self::class, 'admin_box' ) );
	}

	public static function available(): bool {
		return function_exists( 'wc_create_order' );
	}

	/**
	 * Crea l'ordine "in attesa di pagamento". Restituisce l'ordine oppure null se WooCommerce non riesce.
	 *
	 * @param list<int>            $entry_ids
	 * @param array<string,mixed>  $quote
	 */
	public static function create( int $user_id, array $entry_ids, array $quote ): ?\WC_Order {
		if ( ! self::available() ) {
			return null;
		}
		try {
			$order = wc_create_order( array( 'customer_id' => $user_id, 'created_via' => 'ita-entries' ) );
			if ( ! $order instanceof \WC_Order ) {
				return null;
			}
			$order->set_currency( 'EUR' );
			$order->set_address( self::billing( $user_id ), 'billing' );

			$count = count( $entry_ids );
			// Riga prodotto (senza prodotto del catalogo): così pagina di pagamento, conferma ed email mostrano
			// l'iscrizione come voce dell'ordine, non un subtotale a zero più un costo aggiuntivo.
			$item = new \WC_Order_Item_Product();
			$item->set_name(
				sprintf(
					/* translators: 1: anno dell'edizione, 2: numero di prodotti */
					_n( 'ITA %1$d: iscrizione di %2$d prodotto', 'ITA %1$d: iscrizione di %2$d prodotti', $count, 'ita-entries' ),
					Data::edition_year(),
					$count
				)
			);
			$amount = (string) ( (int) $quote['charge_cents'] / 100 );
			$item->set_quantity( 1 );
			$item->set_subtotal( $amount ); // prezzi IVA esclusa: l'IVA la aggiunge WooCommerce secondo le aliquote impostate
			$item->set_total( $amount );
			$item->add_meta_data( __( 'Prodotti', 'ita-entries' ), implode( ', ', array_map( static fn( $id ): string => get_the_title( (int) $id ), $entry_ids ) ), true );
			$order->add_item( $item );

			$order->update_meta_data( self::META_ENTRIES, array_map( 'intval', $entry_ids ) );
			$order->update_meta_data( self::META_QUOTE, $quote );
			$order->update_meta_data( self::META_PAID_AFTER, (int) $quote['paid_after_cents'] );
			$order->update_meta_data( '_ita_edition_year', Data::edition_year() );
			$order->update_meta_data( '_ita_vat', (string) get_user_meta( $user_id, 'ita_vat', true ) );
			// Email WooCommerce dell'ordine nella lingua scelta dall'azienda, come le email ITA.
			$order->update_meta_data( 'wpml_language', Mailer::user_language( $user_id ) );
			$order->calculate_totals( true );
			$order->set_status( 'pending' );
			$order->save();
			$order->add_order_note( self::note( $entry_ids, $quote ) );
		} catch ( \Throwable $e ) {
			return null;
		}

		update_user_meta( $user_id, self::USER_OPEN_ORDER, $order->get_id() );
		return $order;
	}

	/** Ordine ITA ancora da pagare per l'azienda, se esiste. */
	public static function open_order( int $user_id ): ?\WC_Order {
		$id = (int) get_user_meta( $user_id, self::USER_OPEN_ORDER, true );
		if ( ! $id || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( $id );
		if ( $order instanceof \WC_Order && in_array( $order->get_status(), self::UNPAID, true ) ) {
			return $order;
		}
		return null;
	}

	/** L'azienda può annullare solo prima di aver scelto il bonifico (stato "in attesa di pagamento" o "non riuscito"). */
	public static function can_cancel( \WC_Order $order ): bool {
		return in_array( $order->get_status(), array( 'pending', 'failed' ), true );
	}

	public static function payable( \WC_Order $order ): bool {
		return $order->needs_payment();
	}

	public static function status_changed( int $order_id, string $from, string $to, $order ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $order->get_meta( self::META_ENTRIES ) ) ) {
			return;
		}
		if ( in_array( $to, wc_get_is_paid_statuses(), true ) ) {
			self::apply_payment( $order );
		} elseif ( 'cancelled' === $to ) {
			self::release( $order );
		}
	}

	/** Pagamento ricevuto: prodotti confermati e totale versato aggiornato, una volta sola. */
	private static function apply_payment( \WC_Order $order ): void {
		if ( $order->get_meta( self::META_APPLIED ) ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		foreach ( (array) $order->get_meta( self::META_ENTRIES ) as $entry_id ) {
			$entry_id = (int) $entry_id;
			$status   = Data::status( $entry_id );
			if ( 'awaiting_payment' === $status ) {
				Data::set_status( $entry_id, 'confirmed', 'pagamento ordine #' . $order->get_order_number() );
			} elseif ( 'free_expired' === $status ) {
				// Quota pagata dopo la gratuità scaduta: se il campione idoneo è già arrivato, va direttamente in "ricevuto".
				Data::set_status( $entry_id, Samples::has_valid_sample( $entry_id ) ? 'sample_received' : 'confirmed', 'quota pagata dopo la gratuità scaduta, ordine #' . $order->get_order_number() );
			}
		}
		$paid  = (int) get_user_meta( $user_id, 'ita_paid_cents', true );
		$after = max( $paid, (int) $order->get_meta( self::META_PAID_AFTER ) );
		update_user_meta( $user_id, 'ita_paid_cents', $after );
		self::clear_open( $user_id, $order->get_id() );

		$order->update_meta_data( self::META_APPLIED, gmdate( 'c' ) );
		$order->save_meta_data();
		/* translators: %s: totale versato dall'azienda */
		$order->add_order_note( sprintf( __( 'ITA: prodotti confermati. Totale versato dall\'azienda: %s.', 'ita-entries' ), Messages::money( $after ) ) );
	}

	/** Ordine annullato prima del pagamento: i prodotti tornano in bozza e si possono riconfermare. */
	private static function release( \WC_Order $order ): void {
		if ( $order->get_meta( self::META_APPLIED ) ) {
			return; // già pagato: nessun rimborso, i prodotti restano confermati
		}
		foreach ( (array) $order->get_meta( self::META_ENTRIES ) as $entry_id ) {
			$entry_id = (int) $entry_id;
			if ( 'free_expired' === Data::status( $entry_id ) && get_post_meta( $entry_id, 'ita_free_lost', true ) ) {
				// Quota della gratuità scaduta non pagata: il prodotto torna gratuito-scaduto, l'azienda può ancora scegliere.
				update_post_meta( $entry_id, 'ita_free', '1' );
				delete_post_meta( $entry_id, 'ita_free_lost' );
				continue;
			}
			if ( 'awaiting_payment' === Data::status( $entry_id ) ) {
				Data::set_status( $entry_id, 'draft', 'ordine #' . $order->get_order_number() . ' annullato' );
				if ( get_post_meta( $entry_id, 'ita_free', true ) ) {
					delete_post_meta( $entry_id, 'ita_free' ); // la gratuità si riassegna alla prossima conferma
				}
			}
		}
		self::clear_open( (int) $order->get_customer_id(), $order->get_id() );
		$order->add_order_note( __( 'ITA: ordine annullato, i prodotti sono tornati in bozza.', 'ita-entries' ) );
	}

	private static function clear_open( int $user_id, int $order_id ): void {
		if ( (int) get_user_meta( $user_id, self::USER_OPEN_ORDER, true ) === $order_id ) {
			delete_user_meta( $user_id, self::USER_OPEN_ORDER );
		}
	}

	/** Dati di fatturazione presi dal profilo azienda (sede oppure indirizzo di fatturazione separato). */
	private static function billing( int $user_id ): array {
		$m    = static fn( string $key ): string => (string) get_user_meta( $user_id, 'ita_' . $key, true );
		$same = '0' !== $m( 'billing_same' );
		$user = get_userdata( $user_id );
		return array(
			'first_name' => $m( 'referent_name' ),
			'company'    => $m( 'company_name' ),
			'address_1'  => $same ? $m( 'address' ) : $m( 'billing_address' ),
			'city'       => $same ? $m( 'city' ) : $m( 'billing_city' ),
			'state'      => $same ? $m( 'state' ) : $m( 'billing_state' ),
			'postcode'   => $same ? $m( 'zip' ) : $m( 'billing_zip' ),
			'country'    => $m( 'country' ),
			'email'      => $user ? $user->user_email : '',
			'phone'      => $m( 'referent_phone' ),
		);
	}

	/** Traccia del calcolo, leggibile dal gestore nelle note dell'ordine. */
	private static function note( array $entry_ids, array $quote ): string {
		$names = array_map( static fn( $id ): string => get_the_title( (int) $id ) . ' (#' . (int) $id . ')', $entry_ids );
		return sprintf(
			/* translators: 1: prodotti, 2: totale prodotti, 3: di cui gratuiti, 4: sconto, 5: teorico, 6: già versato, 7: da pagare */
			__( 'ITA: conferma di %1$s. Totale prodotti %2$d (gratuiti %3$d), sconto %4$d%%, totale teorico %5$s, già versato %6$s, da pagare %7$s IVA esclusa.', 'ita-entries' ),
			implode( ', ', $names ),
			(int) $quote['total_products'],
			(int) $quote['free_products'],
			(int) $quote['discount_percent'],
			Messages::money( (int) $quote['theoretical_cents'] ),
			Messages::money( (int) $quote['paid_before_cents'] ),
			Messages::money( (int) $quote['charge_cents'] )
		);
	}

	/** Nella pagina dell'ordine nel pannello: P.IVA e prodotti collegati. */
	public static function admin_box( $order ): void {
		if ( ! $order instanceof \WC_Order || ! is_array( $order->get_meta( self::META_ENTRIES ) ) ) {
			return;
		}
		echo '<p class="form-field form-field-wide"><strong>' . esc_html__( 'ITA', 'ita-entries' ) . '</strong><br>';
		echo esc_html__( 'Partita IVA', 'ita-entries' ) . ': ' . esc_html( (string) $order->get_meta( '_ita_vat' ) ) . '<br>';
		foreach ( (array) $order->get_meta( self::META_ENTRIES ) as $entry_id ) {
			$link = get_edit_post_link( (int) $entry_id );
			echo '&bull; ' . ( $link ? '<a href="' . esc_url( $link ) . '">' : '' ) . esc_html( get_the_title( (int) $entry_id ) ) . ( $link ? '</a>' : '' ) . '<br>';
		}
		echo '</p>';
	}
}
