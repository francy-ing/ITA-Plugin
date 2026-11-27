<?php
declare(strict_types=1);

namespace ITA_Entries;

/** Shortcode [ita_entries]: elenco dei prodotti dell'azienda e scheda prodotto (bozza). */
final class Entries {

	private const PHOTO_MIMES = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
	);

	/** @var array<string,string> */
	private static array $errors = array();

	/** @var array<string,mixed> */
	private static array $input = array();

	private static int $input_entry = -1;

	public static function init(): void {
		add_shortcode( 'ita_entries', array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ) );
	}

	private static function can_use(): bool {
		return is_user_logged_in() && Data::is_company();
	}

	/** Ogni azienda vede e modifica solo i propri prodotti, nessuna eccezione (nemmeno l'amministratore). */
	private static function owns( int $entry_id ): bool {
		$entry = get_post( $entry_id );
		return $entry instanceof \WP_Post
			&& Data::CPT === $entry->post_type
			&& (int) $entry->post_author === get_current_user_id();
	}

	/** @return array<string,mixed> */
	private static function rules(): array {
		return Data::entry_rules();
	}

	/** Indirizzo della scheda Prodotti dell'area riservata, oppure della pagina con lo shortcode. */
	private static function base_url(): string {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( Account::PRODUCTS ) ) {
			return Data::products_url();
		}
		$permalink = get_permalink();
		return is_string( $permalink ) ? $permalink : home_url( '/' );
	}

	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::can_use() ) {
			return;
		}
		$action = $_POST['ita_action'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification -- verificato in ogni azione
		if ( 'save_entry' === $action ) {
			self::save();
		} elseif ( 'confirm_entries' === $action ) {
			self::confirm();
		} elseif ( 'cancel_order' === $action ) {
			self::cancel_order();
		} elseif ( 'pay_expired' === $action || 'renounce_expired' === $action ) {
			self::expired_choice( $action );
		}
	}

	private static function save(): void {
		$post = wp_unslash( $_POST );
		if ( ! is_array( $post ) ) {
			return;
		}
		$entry_id = isset( $post['entry_id'] ) ? absint( $post['entry_id'] ) : 0;

		$nonce = isset( $post['ita_nonce'] ) && is_string( $post['ita_nonce'] ) ? $post['ita_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_save_entry_' . $entry_id ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		if ( $entry_id ) {
			if ( ! self::owns( $entry_id ) || ! Data::editable( $entry_id ) ) {
				wp_die( esc_html__( 'Non puoi modificare questo prodotto.', 'ita-entries' ), '', array( 'response' => 403 ) );
			}
		}

		$post['__submitted'] = true;
		self::$input         = $post;
		self::$input_entry   = $entry_id;

		$rules    = self::rules();
		$has_photo = $entry_id && (int) get_post_meta( $entry_id, 'ita_photo_id', true );
		$result    = Validator::entry( $post, $rules, false, $has_photo );
		if ( $result['errors'] ) {
			self::$errors = $result['errors'];
			return;
		}
		$clean = $result['clean'];
		// Il modulo mostra le categorie nella lingua di chi naviga; sul prodotto si salva quella italiana.
		$clean['subcategory_id'] = Data::term_canonical( (int) $clean['subcategory_id'] );

		$before = $entry_id ? self::snapshot( $entry_id ) : array();
		if ( $entry_id ) {
			wp_update_post( array( 'ID' => $entry_id, 'post_title' => $clean['name'] ) );
		} else {
			$entry_id = wp_insert_post(
				array(
					'post_type'   => Data::CPT,
					'post_status' => 'publish',
					'post_title'  => $clean['name'],
					'post_author' => get_current_user_id(),
				)
			);
			if ( ! is_int( $entry_id ) || $entry_id <= 0 ) {
				self::$errors['name'] = 'invalid_choice';
				return;
			}
			Data::set_status( $entry_id, 'draft', 'creato dall\'azienda' );
			update_post_meta( $entry_id, 'ita_edition_year', Data::edition_year() );
		}
		self::$input_entry = $entry_id;

		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' === $field ) {
				continue;
			}
			$value = $clean[ $field ];
			update_post_meta( $entry_id, 'ita_' . $field, is_bool( $value ) ? ( $value ? '1' : '0' ) : $value );
		}
		self::assign_category( $entry_id, (int) $clean['subcategory_id'] );
		self::log_changes( $entry_id, $before, self::snapshot( $entry_id ), array() === $before );

		list( $photo_id, $photo_error ) = self::upload_photo( $entry_id );
		if ( '' !== $photo_error ) {
			wp_safe_redirect( add_query_arg( array( 'ita_entry' => $entry_id, 'ita_notice' => $photo_error ), self::base_url() ) );
			exit;
		}
		if ( $photo_id ) {
			$old = (int) get_post_meta( $entry_id, 'ita_photo_id', true );
			update_post_meta( $entry_id, 'ita_photo_id', $photo_id );
			self::log_changes( $entry_id, array( 'photo' => $old ? (string) $old : '' ), array( 'photo' => (string) $photo_id ), false );
			if ( $old && $old !== $photo_id ) {
				wp_delete_attachment( $old, true );
			}
		}

		// Scheda completa: si torna all'elenco, dove si può confermare. Altrimenti si resta sulla scheda per completarla.
		if ( self::complete( $entry_id, $rules ) ) {
			self::back_to_list( 'draft' === Data::status( $entry_id ) ? 'saved_complete' : 'saved' );
		}
		wp_safe_redirect( add_query_arg( array( 'ita_entry' => $entry_id, 'ita_notice' => 'saved' ), self::base_url() ) );
		exit;
	}

	/** Valori della scheda come li vede una persona (categoria per nome), per lo storico delle modifiche. */
	public static function snapshot( int $entry_id ): array {
		$out = array( 'name' => (string) get_the_title( $entry_id ) );
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' !== $field ) {
				$out[ $field ] = Data::display_value( $field, get_post_meta( $entry_id, 'ita_' . $field, true ) );
			}
		}
		return $out;
	}

	/**
	 * Storico delle modifiche alla scheda (richiesta di Simone: ogni iscrizione ricostruibile).
	 * Ogni salvataggio aggiunge una riga con i soli campi cambiati, valore di prima e di dopo.
	 */
	public static function log_changes( int $entry_id, array $before, array $after, bool $created, string $source = 'company' ): void {
		$changes = array();
		foreach ( $after as $field => $value ) {
			$old = (string) ( $before[ $field ] ?? '' );
			if ( $created ? '' !== (string) $value : $old !== (string) $value ) {
				$changes[ $field ] = array( $old, (string) $value );
			}
		}
		if ( $changes ) {
			add_post_meta( $entry_id, 'ita_change_log', array( 'at' => gmdate( 'c' ), 'by' => get_current_user_id(), 'source' => $source, 'created' => $created, 'changes' => $changes ) );
		}
	}

	public static function assign_category( int $entry_id, int $sub_id ): void {
		if ( $sub_id <= 0 ) {
			wp_set_object_terms( $entry_id, array(), Data::TAX );
			return;
		}
		$term  = get_term( $sub_id, Data::TAX );
		$terms = array( $sub_id );
		if ( $term instanceof \WP_Term && $term->parent ) {
			$terms[] = (int) $term->parent;
		}
		wp_set_object_terms( $entry_id, $terms, Data::TAX );
	}

	// ---- Conferma dei prodotti ----

	/** @return list<\WP_Post> prodotti dell'azienda, dal più vecchio */
	private static function company_entries( int $user_id ): array {
		return get_posts(
			array(
				'post_type'   => Data::CPT,
				'author'      => $user_id,
				'numberposts' => -1,
				'post_status' => 'any',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/** @return array{draft:int,confirmed:int} */
	public static function counts( int $user_id ): array {
		$counts = array( 'draft' => 0, 'confirmed' => 0 );
		foreach ( self::company_entries( $user_id ) as $entry ) {
			$status = Data::status( $entry->ID );
			if ( 'draft' === $status ) {
				++$counts['draft'];
			} elseif ( 'awaiting_payment' !== $status ) {
				++$counts['confirmed'];
			}
		}
		return $counts;
	}

	/** Bozza completa e ammissibile: si può confermare. */
	private static function confirmable( int $entry_id, array $rules ): bool {
		return self::owns( $entry_id ) && 'draft' === Data::status( $entry_id ) && self::complete( $entry_id, $rules );
	}

	/** Scheda con tutti i dati richiesti per la conferma e prodotto ammissibile. */
	private static function complete( int $entry_id, array $rules ): bool {
		$check = self::check( $entry_id, $rules );
		return ! $check['missing'] && ! $check['not_eligible'];
	}

	/**
	 * Cosa manca alla scheda per la conferma.
	 *
	 * @return array{missing:list<string>,not_eligible:bool} etichette dei campi mancanti o non validi
	 */
	private static function check( int $entry_id, array $rules ): array {
		$has_photo = (bool) (int) get_post_meta( $entry_id, 'ita_photo_id', true );
		$result    = Validator::entry( self::stored_values( $entry_id ), $rules, true, $has_photo );
		return array(
			'missing'      => array_values( array_map( array( Messages::class, 'field_label' ), array_keys( $result['errors'] ) ) ),
			'not_eligible' => 'not_eligible' === ( $result['eligibility']['status'] ?? '' ),
		);
	}

	/** Anteprima grande della foto nella scheda prodotto. */
	private static function photo_preview( int $photo_id ): string {
		return Data::photo_thumb( $photo_id, 150 );
	}

	/** @return list<int> id richiesti, senza doppioni, in ordine di creazione */
	private static function requested_ids( array $source ): array {
		$ids = isset( $source['entries'] ) && is_array( $source['entries'] ) ? array_map( 'absint', $source['entries'] ) : array();
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Calcolo per l'azienda corrente: conta i prodotti già confermati (tutto tranne le bozze) e la gratuità già assegnata.
	 *
	 * @return array<string,mixed>
	 */
	private static function plan_for( int $user_id, int $new_products ): array {
		$confirmed = 0;
		$free      = false;
		foreach ( self::company_entries( $user_id ) as $entry ) {
			if ( 'draft' === Data::status( $entry->ID ) ) {
				continue;
			}
			++$confirmed;
			$free = $free || (bool) get_post_meta( $entry->ID, 'ita_free', true );
		}
		return Confirmation::plan(
			new Pricing( Data::pricing_config() ),
			$confirmed,
			$free,
			$new_products,
			(int) get_user_meta( $user_id, 'ita_paid_cents', true ),
			(string) get_user_meta( $user_id, 'ita_revenue_bracket', true ),
			'social_approved' === get_user_meta( $user_id, 'ita_account_status', true ),
			Data::free_open()
		);
	}

	private static function back_to_list( string $notice ): void {
		wp_safe_redirect( add_query_arg( 'ita_notice', $notice, self::base_url() ) );
		exit;
	}

	private static function confirm(): void {
		$post = wp_unslash( $_POST );
		if ( ! is_array( $post ) ) {
			return;
		}
		$nonce = isset( $post['ita_nonce'] ) && is_string( $post['ita_nonce'] ) ? $post['ita_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_confirm_entries' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$user_id = get_current_user_id();
		$ids     = self::requested_ids( $post );

		if ( empty( $post['accept'] ) ) {
			wp_safe_redirect( add_query_arg( array( 'ita_confirm' => 1, 'entries' => $ids, 'ita_notice' => 'accept_required' ), self::base_url() ) );
			exit;
		}
		if ( ! Mailer::is_verified( $user_id ) ) {
			self::back_to_list( 'email_unverified' );
		}
		if ( Rules::needs_acceptance( $user_id ) ) {
			self::back_to_list( 'rules_needed' );
		}
		if ( Orders::open_order( $user_id ) ) {
			self::back_to_list( 'open_order' );
		}
		$rules = self::rules();
		if ( ! $ids || count( $ids ) !== count( array_filter( $ids, static fn( int $id ): bool => self::confirmable( $id, $rules ) ) ) ) {
			self::back_to_list( 'not_confirmable' );
		}
		try {
			$quote = self::plan_for( $user_id, count( $ids ) );
		} catch ( \InvalidArgumentException $e ) {
			self::back_to_list( 'pricing_error' );
		}

		$charge = (int) $quote['charge_cents'];
		if ( $charge > 0 && ! Orders::available() ) {
			self::back_to_list( 'order_failed' );
		}
		if ( $quote['grant_free'] ) {
			update_post_meta( $ids[0], 'ita_free', '1' );
		}
		$now = gmdate( 'c' );
		foreach ( $ids as $id ) {
			Data::set_status( $id, $charge > 0 ? 'awaiting_payment' : 'confirmed', 'conferma dell\'azienda' );
			update_post_meta( $id, 'ita_confirmed_at', $now );
		}

		$order = null;
		if ( $charge > 0 ) {
			$order = Orders::create( $user_id, $ids, $quote );
			if ( ! $order ) {
				foreach ( $ids as $id ) {
					Data::set_status( $id, 'draft', 'ordine non creato' );
					delete_post_meta( $id, 'ita_confirmed_at' );
				}
				delete_post_meta( $ids[0], 'ita_free' );
				self::back_to_list( 'order_failed' );
			}
		} else {
			$paid = (int) get_user_meta( $user_id, 'ita_paid_cents', true );
			update_user_meta( $user_id, 'ita_paid_cents', max( $paid, (int) $quote['paid_after_cents'] ) );
			Mailer::send_confirmed( $user_id, $ids ); // con pagamento, l'avviso è dentro l'email "Ordine completato"
		}

		// Traccia di ogni calcolo, per poterlo verificare in caso di dubbi.
		add_user_meta(
			$user_id,
			'ita_confirmation',
			array(
				'at'       => $now,
				'entries'  => $ids,
				'quote'    => $quote,
				'order_id' => $order ? $order->get_id() : 0,
				'rules'    => Rules::label( Rules::current_id() ), // versione del regolamento in vigore alla conferma
			)
		);

		if ( $order ) {
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}
		self::back_to_list( 'confirmed' );
	}

	private static function cancel_order(): void {
		$nonce = isset( $_POST['ita_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_cancel_order' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$order = Orders::open_order( get_current_user_id() );
		if ( $order && Orders::can_cancel( $order ) ) {
			$order->update_status( 'cancelled', __( 'Annullato dall\'azienda dall\'area riservata.', 'ita-entries' ) );
			self::back_to_list( 'cancelled' );
		}
		self::back_to_list( 'open_order' );
	}

	/**
	 * Quota per un prodotto la cui gratuità è scaduta: diventa un prodotto a pagamento a tutti gli effetti.
	 * Stesso calcolo delle conferme (totale teorico sul numero di prodotti, meno il già versato), senza gratuiti.
	 *
	 * @return array<string,mixed>
	 */
	private static function expired_quote( int $user_id ): array {
		$count = 0;
		foreach ( self::company_entries( $user_id ) as $entry ) {
			if ( 'draft' !== Data::status( $entry->ID ) ) {
				++$count;
			}
		}
		$pricing = new Pricing( Data::pricing_config() );
		$quote   = $pricing->quote(
			$count,
			(int) get_user_meta( $user_id, 'ita_paid_cents', true ),
			(string) get_user_meta( $user_id, 'ita_revenue_bracket', true ),
			0,
			'social_approved' === get_user_meta( $user_id, 'ita_account_status', true )
		);
		$quote['grant_free']   = false;
		$quote['new_products'] = 1;
		return $quote;
	}

	/** Gratuità scaduta: l'azienda paga la quota oppure rinuncia. */
	private static function expired_choice( string $action ): void {
		$nonce    = isset( $_POST['ita_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_nonce'] ) ) : '';
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		if ( ! wp_verify_nonce( $nonce, 'ita_expired_' . $entry_id ) || ! self::owns( $entry_id ) || 'free_expired' !== Data::status( $entry_id ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$user_id = get_current_user_id();
		if ( 'renounce_expired' === $action ) {
			Data::set_status( $entry_id, 'excluded', 'rinuncia dell\'azienda dopo la gratuità scaduta' );
			self::back_to_list( 'renounced' );
		}
		if ( Orders::open_order( $user_id ) ) {
			self::back_to_list( 'open_order' );
		}
		try {
			$quote = self::expired_quote( $user_id );
		} catch ( \InvalidArgumentException $e ) {
			self::back_to_list( 'pricing_error' );
		}
		// Da qui il prodotto non è più gratuito; se l'ordine viene annullato la gratuità torna (Orders::release).
		delete_post_meta( $entry_id, 'ita_free' );
		update_post_meta( $entry_id, 'ita_free_lost', '1' );
		if ( (int) $quote['charge_cents'] <= 0 ) {
			Data::set_status( $entry_id, Samples::has_valid_sample( $entry_id ) ? 'sample_received' : 'confirmed', 'gratuità scaduta, nessuna quota da pagare' );
			$paid = (int) get_user_meta( $user_id, 'ita_paid_cents', true );
			update_user_meta( $user_id, 'ita_paid_cents', max( $paid, (int) $quote['paid_after_cents'] ) );
			self::back_to_list( 'expired_paid' );
		}
		$order = Orders::create( $user_id, array( $entry_id ), $quote );
		if ( ! $order ) {
			update_post_meta( $entry_id, 'ita_free', '1' );
			delete_post_meta( $entry_id, 'ita_free_lost' );
			self::back_to_list( 'order_failed' );
		}
		add_user_meta( $user_id, 'ita_confirmation', array( 'at' => gmdate( 'c' ), 'entries' => array( $entry_id ), 'quote' => $quote, 'order_id' => $order->get_id(), 'type' => 'free_expired' ) );
		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/** Pulsanti "Paga la quota" e "Rinuncia" per un prodotto con gratuità scaduta. */
	private static function expired_actions( int $entry_id ): string {
		try {
			$quote = self::expired_quote( get_current_user_id() );
			/* translators: %s: importo */
			$pay = sprintf( __( 'Paga la quota (%s + IVA)', 'ita-entries' ), Messages::money( (int) $quote['charge_cents'] ) );
		} catch ( \InvalidArgumentException $e ) {
			return '';
		}
		$form = static function ( string $action, string $label, string $class ) use ( $entry_id ): string {
			return '<form method="post" class="ita-inline-form"><input type="hidden" name="ita_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="entry_id" value="' . (int) $entry_id . '">'
				. wp_nonce_field( 'ita_expired_' . $entry_id, 'ita_nonce', true, false )
				. '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		};
		return $form( 'pay_expired', $pay, 'ita-link-button' ) . $form( 'renounce_expired', __( 'Rinuncia al prodotto', 'ita-entries' ), 'ita-link-button' );
	}

	/** Avviso del pagamento in sospeso, con i pulsanti per pagare o annullare. Vuoto se non c'è. */
	public static function open_order_notice(): string {
		$order = is_user_logged_in() ? Orders::open_order( get_current_user_id() ) : null;
		if ( ! $order ) {
			return '';
		}
		$amount = Messages::money( (int) round( (float) $order->get_total() * 100 ) );
		$html   = '<div class="ita-notice">';
		if ( Orders::payable( $order ) ) {
			/* translators: 1: importo, 2: numero dell'ordine */
			$html .= '<p>' . esc_html( sprintf( __( 'Hai un pagamento da completare: %1$s (ordine n. %2$s). I prodotti restano in attesa di pagamento finché non è registrato.', 'ita-entries' ), $amount, $order->get_order_number() ) ) . '</p>';
			$html .= '<p><a class="fusion-button button-default button-flat button-medium" href="' . esc_url( $order->get_checkout_payment_url() ) . '">' . esc_html__( 'Paga ora', 'ita-entries' ) . '</a></p>';
		} else {
			/* translators: 1: importo, 2: numero dell'ordine */
			$html .= '<p>' . esc_html( sprintf( __( 'Pagamento di %1$s in attesa (ordine n. %2$s): appena ITA registra il bonifico, i prodotti passano a "Confermato".', 'ita-entries' ), $amount, $order->get_order_number() ) ) . ' <a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html__( 'Vedi l\'ordine', 'ita-entries' ) . '</a></p>';
		}
		if ( Orders::can_cancel( $order ) ) {
			$html .= '<form method="post" class="ita-inline-form"><input type="hidden" name="ita_action" value="cancel_order">'
				. wp_nonce_field( 'ita_cancel_order', 'ita_nonce', true, false )
				. '<button type="submit" class="ita-link-button">' . esc_html__( 'Annulla e riporta i prodotti in bozza', 'ita-entries' ) . '</button></form>';
		}
		$html .= '<p class="ita-hint">' . esc_html__( 'Per confermare altri prodotti completa prima questo pagamento.', 'ita-entries' ) . '</p>';
		return $html . '</div>';
	}

	/** Riepilogo prima della conferma: prodotti scelti, calcolo dell'importo e accettazione. */
	private static function review(): string {
		$user_id = get_current_user_id();
		$ids     = self::requested_ids( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification -- sola lettura
		$back    = '<p><a href="' . esc_url( remove_query_arg( array( 'ita_confirm', 'entries', 'ita_notice' ), self::base_url() ) ) . '">&larr; ' . esc_html__( 'Torna ai tuoi prodotti', 'ita-entries' ) . '</a></p>';

		if ( ! Mailer::is_verified( $user_id ) ) {
			return $back . Mailer::unverified_notice();
		}
		if ( Rules::needs_acceptance( $user_id ) ) {
			return $back . Rules::reaccept_box();
		}
		if ( Orders::open_order( $user_id ) ) {
			return $back . self::open_order_notice();
		}
		$rules = self::rules();
		if ( ! $ids || count( $ids ) !== count( array_filter( $ids, static fn( int $id ): bool => self::confirmable( $id, $rules ) ) ) ) {
			return $back . '<p class="ita-error" role="alert">' . esc_html( Messages::notice( 'not_confirmable' ) ) . '</p>';
		}
		try {
			$q = self::plan_for( $user_id, count( $ids ) );
		} catch ( \InvalidArgumentException $e ) {
			return $back . '<p class="ita-error" role="alert">' . esc_html( Messages::notice( 'pricing_error' ) ) . '</p>';
		}
		$charge = (int) $q['charge_cents'];

		$html  = $back . self::notices();
		$html .= '<h3>' . esc_html__( 'Riepilogo della conferma', 'ita-entries' ) . '</h3><ul>';
		foreach ( $ids as $i => $id ) {
			$free  = $q['grant_free'] && 0 === $i ? ' &ndash; <strong>' . esc_html__( 'gratuito', 'ita-entries' ) . '</strong>' : '';
			$html .= '<li>' . esc_html( get_the_title( $id ) ) . $free . '</li>';
		}
		$html .= '</ul>';

		$rows = array(
			__( 'Prodotti già confermati', 'ita-entries' )  => (string) ( (int) $q['total_products'] - count( $ids ) ),
			__( 'Prodotti che confermi ora', 'ita-entries' ) => (string) count( $ids ),
			__( 'Totale prodotti', 'ita-entries' )           => (string) $q['total_products'],
		);
		if ( ! $q['social_approved'] ) {
			$rows[ __( 'Di cui gratuiti', 'ita-entries' ) ]             = (string) $q['free_products'];
			$rows[ __( 'Sconto quantità', 'ita-entries' ) ]             = $q['discount_percent'] . '%';
			$rows[ __( 'Totale complessivo', 'ita-entries' ) ]          = Messages::money( (int) $q['theoretical_cents'] );
			$rows[ __( 'Già versato', 'ita-entries' ) ]                 = Messages::money( (int) $q['paid_before_cents'] );
		}
		$html .= '<table class="ita-table"><tbody>';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		$html .= '<tr class="ita-total"><th scope="row">' . esc_html__( 'Da pagare ora (IVA esclusa)', 'ita-entries' ) . '</th><td>' . esc_html( Messages::money( $charge ) ) . '</td></tr>';
		$html .= '</tbody></table>';

		if ( $q['social_approved'] ) {
			$html .= '<p>' . esc_html__( 'Il tuo account è Social Approved: non c\'è nulla da pagare.', 'ita-entries' ) . '</p>';
		} elseif ( 0 === $charge && (int) $q['paid_before_cents'] > 0 ) {
			$html .= '<p>' . esc_html__( 'Con lo sconto sul nuovo totale dei prodotti non c\'è nulla da pagare: il totale versato resta invariato.', 'ita-entries' ) . '</p>';
		}
		if ( $q['grant_free'] ) {
			$html .= '<p>' . esc_html(
				sprintf(
					/* translators: 1: nome del prodotto, 2: data */
					__( '"%1$s" è il tuo prodotto gratuito: resta gratuito se il campione arriva entro il %2$s. Altrimenti potrai pagarne la quota oppure rinunciare.', 'ita-entries' ),
					get_the_title( $ids[0] ),
					Data::date_words( Data::free_sample_deadline()->getTimestamp() )
				)
			) . '</p>';
		}
		if ( $charge > 0 ) {
			$html .= '<p>' . esc_html__( 'Dopo la conferma potrai pagare con carta o bonifico. All\'importo si aggiunge l\'IVA, se dovuta. I prodotti restano "in attesa di pagamento" finché il pagamento non è registrato.', 'ita-entries' ) . '</p>';
		}

		$accept_error = 'accept_required' === ( $_GET['ita_notice'] ?? '' ) ? array( 'accept' => 'consent_required' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$html        .= '<form method="post" class="ita-form" novalidate><input type="hidden" name="ita_action" value="confirm_entries">';
		$html        .= wp_nonce_field( 'ita_confirm_entries', 'ita_nonce', true, false );
		foreach ( $ids as $id ) {
			$html .= '<input type="hidden" name="entries[]" value="' . (int) $id . '">';
		}
		$html .= Form::checkbox( 'accept', __( 'Ho capito che le quote non sono rimborsabili e che il campione deve arrivare entro la scadenza indicata nel regolamento, con spedizione e dogana a mio carico (obbligatorio)', 'ita-entries' ), array(), $accept_error );
		return $html . Form::button( $charge > 0 ? __( 'Conferma e vai al pagamento', 'ita-entries' ) : __( 'Conferma i prodotti', 'ita-entries' ) ) . '</form>';
	}

	/** @return array{0:int,1:string} id dell'allegato e codice errore */
	public static function upload_photo( int $entry_id ): array {
		$file = $_FILES['photo'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! is_array( $file ) || UPLOAD_ERR_NO_FILE === ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return array( 0, '' );
		}
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			return array( 0, UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] ? 'photo_too_large' : 'photo_upload' );
		}
		if ( (int) $file['size'] > 5 * MB_IN_BYTES ) {
			return array( 0, 'photo_too_large' );
		}
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], (string) $file['name'], self::PHOTO_MIMES );
		if ( empty( $check['type'] ) ) {
			return array( 0, 'photo_type' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$id = media_handle_upload( 'photo', $entry_id, array(), array( 'test_form' => false, 'mimes' => self::PHOTO_MIMES ) );
		return is_wp_error( $id ) ? array( 0, 'photo_upload' ) : array( (int) $id, '' );
	}

	public static function render(): string {
		wp_enqueue_style( 'ita-forms' );
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Accedi per vedere i tuoi prodotti.', 'ita-entries' ) . ' <a href="' . esc_url( wp_login_url( self::base_url() ) ) . '">' . esc_html__( 'Accedi', 'ita-entries' ) . '</a></p>';
		}
		if ( ! self::can_use() ) {
			return '<p>' . esc_html__( 'Questa pagina è riservata alle aziende partecipanti.', 'ita-entries' ) . '</p>';
		}

		if ( isset( $_GET['ita_ship'] ) && self::owns( absint( $_GET['ita_ship'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return self::shipping_sheet( absint( $_GET['ita_ship'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( isset( $_GET['ita_confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return self::review();
		}
		$view = isset( $_GET['ita_entry'] ) ? sanitize_text_field( wp_unslash( $_GET['ita_entry'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'new' === $view ) {
			return self::form( 0 );
		}
		if ( '' !== $view && ctype_digit( $view ) && self::owns( (int) $view ) ) {
			return self::form( (int) $view );
		}
		return self::list();
	}

	private static function list(): string {
		$user_id = get_current_user_id();
		$entries = self::company_entries( $user_id );
		$open    = self::open_order_notice();
		$verify  = Mailer::unverified_notice() . Rules::reaccept_box();

		$html  = self::notices() . $verify . $open;
		$html .= '<p><a class="fusion-button button-default button-flat button-medium" href="' . esc_url( add_query_arg( 'ita_entry', 'new', self::base_url() ) ) . '">' . esc_html__( 'Aggiungi un prodotto', 'ita-entries' ) . '</a></p>';

		if ( ! $entries ) {
			return $html . '<p>' . esc_html__( 'Non hai ancora inserito nessun prodotto.', 'ita-entries' ) . '</p>';
		}

		$rules       = self::rules();
		$selectable  = 0;
		$rows        = '';
		foreach ( $entries as $entry ) {
			$category = Data::category_label( (int) get_post_meta( $entry->ID, 'ita_subcategory_id', true ) );
			$status = Data::status( $entry->ID );
			$label  = Messages::status_label( $status );
			if ( get_post_meta( $entry->ID, 'ita_free', true ) ) {
				$label .= ' (' . __( 'gratuito', 'ita-entries' ) . ')';
			}
			$check    = self::check( $entry->ID, $rules );
			$complete = ! $check['missing'] && ! $check['not_eligible'];
			if ( $check['not_eligible'] ) {
				$sheet = '<span class="ita-error">' . esc_html__( 'Non può partecipare: apri la scheda per i dettagli', 'ita-entries' ) . '</span>';
			} elseif ( $check['missing'] ) {
				$sheet = '<span class="ita-hint">' . esc_html__( 'Manca:', 'ita-entries' ) . ' ' . esc_html( implode( ', ', $check['missing'] ) ) . '</span>';
			} else {
				$sheet = esc_html__( 'Completa', 'ita-entries' );
			}
			$pick = '';
			if ( 'draft' === $status && '' === $open && '' === $verify && $complete ) {
				++$selectable;
				$pick = '<input type="checkbox" name="entries[]" value="' . (int) $entry->ID . '" aria-label="' . esc_attr( sprintf( /* translators: %s: nome del prodotto */ __( 'Conferma %s', 'ita-entries' ), $entry->post_title ) ) . '">';
			}
			$thumb  = Data::photo_thumb( (int) get_post_meta( $entry->ID, 'ita_photo_id', true ) );
			$code   = (string) get_post_meta( $entry->ID, 'ita_code', true );
			$window = (string) get_post_meta( $entry->ID, 'ita_window', true );
			$name   = esc_html( $entry->post_title ) . ( '' !== $code ? '<br><span class="ita-hint">' . esc_html( $code ) . '</span>' : '' );
			$state  = esc_html( $label ) . ( '' !== $window ? '<br><span class="ita-hint">' . esc_html__( 'Spedizione:', 'ita-entries' ) . ' ' . esc_html( Data::window_label( $window ) ) . '</span>' : '' );
			$rows  .= '<tr><td>' . $pick . '</td><td>' . $thumb . '</td><td>' . $name . '</td><td>' . ( '' !== $category ? esc_html( $category ) : '&ndash;' ) . '</td><td>' . $state . '</td><td>' . $sheet . '</td><td>';
			$link_text = Data::editable( $entry->ID ) ? __( 'Modifica', 'ita-entries' ) : __( 'Vedi', 'ita-entries' );
			$rows     .= '<a href="' . esc_url( add_query_arg( 'ita_entry', $entry->ID, self::base_url() ) ) . '">' . esc_html( $link_text ) . '</a>';
			if ( 'free_expired' === $status && '' === $open ) {
				$rows .= '<br>' . self::expired_actions( $entry->ID );
			}
			if ( '' !== $window && 'window_assigned' === $status ) {
				$rows .= '<br><a href="' . esc_url( add_query_arg( 'ita_ship', $entry->ID, self::base_url() ) ) . '">' . esc_html__( 'Foglio di spedizione', 'ita-entries' ) . '</a>';
			}
			$rows .= '</td></tr>';
		}

		$html .= '<form method="get" action="' . esc_url( self::base_url() ) . '"><input type="hidden" name="ita_confirm" value="1">';
		$html .= '<table class="ita-table"><thead><tr><th><span class="screen-reader-text">' . esc_html__( 'Seleziona', 'ita-entries' ) . '</span></th><th>' . esc_html__( 'Foto', 'ita-entries' ) . '</th><th>' . esc_html__( 'Prodotto', 'ita-entries' ) . '</th><th>' . esc_html__( 'Categoria', 'ita-entries' ) . '</th><th>' . esc_html__( 'Stato', 'ita-entries' ) . '</th><th>' . esc_html__( 'Scheda', 'ita-entries' ) . '</th><th></th></tr></thead><tbody>';
		$html .= $rows . '</tbody></table>';
		if ( $selectable ) {
			$html .= '<p class="ita-hint">' . esc_html__( 'Seleziona le bozze complete che vuoi confermare: vedrai il riepilogo e l\'importo prima di confermare.', 'ita-entries' ) . '</p>';
			$html .= Form::button( __( 'Conferma i prodotti selezionati', 'ita-entries' ) );
		}
		return $html . '</form>';
	}

	private static function notices(): string {
		$notice = isset( $_GET['ita_notice'] ) ? sanitize_key( wp_unslash( $_GET['ita_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'saved_complete' === $notice ) {
			return '<p class="ita-notice">' . esc_html__( 'Prodotto salvato. La scheda è completa: quando vuoi, selezionalo e confermalo.', 'ita-entries' ) . '</p>';
		}
		if ( 'saved' === $notice ) {
			return '<p class="ita-notice">' . esc_html__( 'Prodotto salvato.', 'ita-entries' ) . '</p>';
		}
		if ( in_array( $notice, array( 'confirmed', 'cancelled', 'renounced', 'expired_paid' ), true ) ) {
			return '<p class="ita-notice">' . esc_html( Messages::notice( $notice ) ) . '</p>';
		}
		if ( in_array( $notice, array( 'open_order', 'not_confirmable', 'pricing_error', 'order_failed', 'email_unverified', 'rules_needed' ), true ) ) {
			return '<p class="ita-error" role="alert">' . esc_html( Messages::notice( $notice ) ) . '</p>';
		}
		if ( in_array( $notice, array( 'photo_too_large', 'photo_type', 'photo_upload' ), true ) ) {
			return '<p class="ita-error" role="alert">' . esc_html__( 'Il prodotto è stato salvato, ma la foto no.', 'ita-entries' ) . ' ' . esc_html( Messages::error( $notice ) ) . '</p>';
		}
		return '';
	}

	/** @return array<string,mixed> */
	/** Valori salvati così come sono (sottocategoria italiana), per validare le modifiche fatte dal pannello. */
	public static function raw_values( int $entry_id ): array {
		$values = array( 'name' => (string) get_the_title( $entry_id ) );
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' !== $field ) {
				$values[ $field ] = (string) get_post_meta( $entry_id, 'ita_' . $field, true );
			}
		}
		return $values;
	}

	private static function stored_values( int $entry_id ): array {
		$values = array( '__submitted' => true, 'name' => (string) get_the_title( $entry_id ) );
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' !== $field ) {
				$values[ $field ] = get_post_meta( $entry_id, 'ita_' . $field, true );
			}
		}
		$sub = (int) ( $values['subcategory_id'] ?? 0 );
		if ( $sub > 0 ) {
			$values['subcategory_id'] = (string) Data::term_localized( $sub );
		}
		return $values;
	}

	private static function form( int $entry_id ): string {
		$rules     = self::rules();
		$posted    = self::$input_entry === $entry_id && array() !== self::$input;
		$values    = $posted ? self::$input : ( $entry_id ? self::stored_values( $entry_id ) : array() );
		$errors    = $posted ? self::$errors : array();
		$photo_id  = $entry_id ? (int) get_post_meta( $entry_id, 'ita_photo_id', true ) : 0;
		$has_photo = $photo_id > 0;

		if ( $entry_id && ! Data::editable( $entry_id ) ) {
			return self::view( $entry_id, $photo_id );
		}

		$html  = '<p><a href="' . esc_url( remove_query_arg( array( 'ita_entry', 'ita_notice' ), self::base_url() ) ) . '">&larr; ' . esc_html__( 'Torna ai tuoi prodotti', 'ita-entries' ) . '</a></p>';
		$html .= self::notices();
		if ( $entry_id ) {
			$html .= self::summary( $values, $rules, $has_photo );
		}

		$html .= '<form method="post" enctype="multipart/form-data" class="ita-form" novalidate>';
		$html .= '<input type="hidden" name="ita_action" value="save_entry"><input type="hidden" name="entry_id" value="' . (int) $entry_id . '">';
		$html .= wp_nonce_field( 'ita_save_entry_' . $entry_id, 'ita_nonce', true, false );

		$html .= '<fieldset><legend>' . esc_html__( 'Prodotto', 'ita-entries' ) . '</legend>';
		// Regolamento, art. 3: prodotti esclusi.
		$html .= '<p class="ita-hint">' . esc_html__( 'Sono ammessi i prodotti food & drink destinati al consumo umano. Non sono ammessi integratori alimentari, prodotti con funzione principalmente terapeutica, medicinale o nutraceutica, e prodotti per l\'alimentazione animale.', 'ita-entries' ) . '</p>';
		$html .= Form::text( 'name', $values, $errors, array( 'required' => true, 'maxlength' => 150 ) );
		$html .= Form::text( 'brand', $values, $errors, array( 'maxlength' => 100 ) );
		$html .= Form::text( 'producer', $values, $errors, array( 'maxlength' => 150 ) );
		$html .= Form::select( 'subcategory_id', self::category_options(), $values, $errors );
		$html .= Form::textarea( 'description', $values, $errors, array( 'hint' => __( 'In italiano o in inglese, a tua scelta.', 'ita-entries' ) ) );
		$html .= Form::select( 'description_lang', array( 'it' => Messages::language_label( 'it' ), 'en' => Messages::language_label( 'en' ) ), $values, $errors );
		$html .= Form::textarea( 'ingredients', $values, $errors, array( 'hint' => __( 'Sempre obbligatori, anche se ce n\'è uno solo.', 'ita-entries' ) ) );
		$html .= Form::text( 'allergens', $values, $errors, array( 'hint' => __( 'Se non ce ne sono, scrivi "Nessuno".', 'ita-entries' ) ) );
		$html .= Form::textarea( 'usage_notes', $values, $errors, array( 'rows' => 3, 'hint' => __( 'Come preparare e servire il prodotto ai giudici (cottura, riscaldamento, diluizione, temperatura di servizio…). Se non ce ne sono, scrivi "Nessuna".', 'ita-entries' ) ) );
		$html .= Form::yes_no( 'special_equipment', $values, $errors, __( 'Se servono attrezzature specialistiche o procedure complesse, contatta ITA prima di iscrivere il prodotto per verificarne la fattibilità.', 'ita-entries' ) );
		$html .= Form::text( 'equipment_notes', $values, $errors, array( 'maxlength' => 500, 'hint' => __( 'Solo se hai risposto sì.', 'ita-entries' ) ) );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Conservazione', 'ita-entries' ) . '</legend>';
		$html .= Form::select( 'refrigeration', array_combine( Validator::REFRIGERATION, array_map( array( Messages::class, 'refrigeration_label' ), Validator::REFRIGERATION ) ), $values, $errors );
		$html .= Form::text( 'storage_temperature', $values, $errors, array( 'maxlength' => 60 ) );
		$html .= Form::text( 'shelf_life', $values, $errors, array( 'maxlength' => 80, 'hint' => __( 'Facoltativa. Data di scadenza o termine minimo di conservazione dei campioni che invierai; puoi aggiungerla anche più avanti, prima della spedizione.', 'ita-entries' ) ) );
		$html .= Form::yes_no( 'is_alcoholic', $values, $errors );
		$html .= Form::text( 'abv', $values, $errors, array( 'hint' => __( 'Solo per i prodotti alcolici.', 'ita-entries' ) ) );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Provenienza e spedizione', 'ita-entries' ) . '</legend>';
		$html .= self::provenance_fields( $values, $errors, $rules );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Foto e consenso', 'ita-entries' ) . '</legend>';
		$photo_control = '<input type="file" id="ita-photo" name="photo" accept="image/jpeg,image/png,image/webp">';
		$photo_hint    = __( 'JPG, PNG o WebP, massimo 5 MB, meglio se almeno 1000 px sul lato maggiore.', 'ita-entries' );
		if ( $has_photo ) {
			$photo_hint .= ' ' . __( 'La foto attuale è qui sotto: caricane un\'altra solo se vuoi sostituirla.', 'ita-entries' );
		}
		$html         .= Form::row( 'photo', Messages::field_label( 'photo' ), $photo_control, $errors, $photo_hint );
		if ( $has_photo ) {
			$html .= '<p>' . self::photo_preview( $photo_id ) . '</p>';
		}
		$html .= Form::checkbox( 'consent_name_photo', __( 'Acconsento all\'uso del nome e della foto del prodotto nell\'archivio e nella comunicazione di ITA', 'ita-entries' ), $values, $errors );
		$html .= '</fieldset>';

		return $html . Form::button( __( 'Salva bozza', 'ita-entries' ) ) . '</form>';
	}

	/** Foglio da stampare e mettere nel pacco: codice, prodotto, azienda, settimana, indirizzo e istruzioni. */
	private static function shipping_sheet( int $entry_id ): string {
		$back   = '<p class="ita-no-print"><a href="' . esc_url( remove_query_arg( array( 'ita_ship', 'ita_notice' ), self::base_url() ) ) . '">&larr; ' . esc_html__( 'Torna ai tuoi prodotti', 'ita-entries' ) . '</a></p>';
		$window = (string) get_post_meta( $entry_id, 'ita_window', true );
		$code   = (string) get_post_meta( $entry_id, 'ita_code', true );
		if ( '' === $window || '' === $code ) {
			return $back . '<p>' . esc_html__( 'Per questo prodotto non è ancora stata assegnata una settimana di spedizione.', 'ita-entries' ) . '</p>';
		}
		$author  = (int) get_post_field( 'post_author', $entry_id );
		$company = (string) get_user_meta( $author, 'ita_company_name', true );
		$rows    = array(
			__( 'Prodotto', 'ita-entries' )                => get_the_title( $entry_id ),
			__( 'Brand', 'ita-entries' )                   => (string) get_post_meta( $entry_id, 'ita_brand', true ),
			__( 'Categoria', 'ita-entries' )               => Data::category_label( (int) get_post_meta( $entry_id, 'ita_subcategory_id', true ) ),
			__( 'Azienda', 'ita-entries' )                 => $company,
			__( 'Conservazione', 'ita-entries' )           => Messages::refrigeration_label( (string) get_post_meta( $entry_id, 'ita_refrigeration', true ) ),
			__( 'Settimana di arrivo', 'ita-entries' )     => Data::window_label( $window ),
		);
		$html  = $back . '<div class="ita-ship-sheet">';
		/* translators: %d: anno dell'edizione */
		$html .= '<p class="ita-ship-title">' . esc_html( sprintf( __( 'International Taste Awards %d – Foglio di spedizione', 'ita-entries' ), Data::edition_year() ) ) . '</p>';
		$html .= '<p class="ita-ship-code">' . esc_html( $code ) . '</p>';
		$html .= '<table class="ita-table"><tbody>';
		foreach ( $rows as $label => $value ) {
			if ( '' !== $value ) {
				$html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
		}
		$html .= '</tbody></table>' . Mailer::shipping_html() . '</div>';
		$html .= '<p class="ita-no-print"><button type="button" class="fusion-button button-default button-flat button-medium" onclick="window.print()">' . esc_html__( 'Stampa', 'ita-entries' ) . '</button></p>';
		return $html;
	}

	/** Scheda in sola lettura, per i prodotti già confermati. */
	private static function view( int $entry_id, int $photo_id ): string {
		$html  = '<p><a href="' . esc_url( remove_query_arg( array( 'ita_entry', 'ita_notice' ), self::base_url() ) ) . '">&larr; ' . esc_html__( 'Torna ai tuoi prodotti', 'ita-entries' ) . '</a></p>';
		$html .= '<p class="ita-hint">' . esc_html__( 'Il prodotto è confermato e la scheda non è più modificabile. Per correzioni scrivi a ITA.', 'ita-entries' ) . '</p>';
		$html .= '<table class="ita-table"><tbody>';
		$html .= '<tr><th scope="row">' . esc_html( Messages::field_label( 'name' ) ) . '</th><td>' . esc_html( get_the_title( $entry_id ) ) . '</td></tr>';
		$html .= '<tr><th scope="row">' . esc_html__( 'Stato', 'ita-entries' ) . '</th><td>' . esc_html( Messages::status_label( Data::status( $entry_id ) ) ) . '</td></tr>';
		$code   = (string) get_post_meta( $entry_id, 'ita_code', true );
		$window = (string) get_post_meta( $entry_id, 'ita_window', true );
		if ( '' !== $code ) {
			$html .= '<tr><th scope="row">' . esc_html__( 'Codice di iscrizione', 'ita-entries' ) . '</th><td>' . esc_html( $code ) . '</td></tr>';
		}
		if ( '' !== $window ) {
			$html .= '<tr><th scope="row">' . esc_html__( 'Settimana di spedizione', 'ita-entries' ) . '</th><td>' . esc_html( Data::window_label( $window ) ) . '</td></tr>';
		}
		$reason = (string) get_post_meta( $entry_id, 'ita_exclusion_reason', true );
		if ( 'excluded' === Data::status( $entry_id ) && '' !== $reason ) {
			$html .= '<tr><th scope="row">' . esc_html__( 'Motivo dell\'esclusione', 'ita-entries' ) . '</th><td>' . nl2br( esc_html( $reason ) ) . '</td></tr>';
		}
		foreach ( Samples::samples( $entry_id ) as $sample ) {
			$text  = Data::date_words( (int) strtotime( (string) ( $sample['date'] ?? '' ) . ' 12:00:00' ) ) . ': ' . mb_strtolower( Samples::outcome_label( $sample ) );
			if ( 'invalid' === ( $sample['outcome'] ?? '' ) && ! empty( $sample['note'] ) ) {
				$text .= '. ' . (string) $sample['note'];
			}
			$html .= '<tr><th scope="row">' . esc_html__( 'Campione ricevuto', 'ita-entries' ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' === $field ) {
				continue;
			}
			$raw = get_post_meta( $entry_id, 'ita_' . $field, true );
			$value = Data::display_value( $field, $raw );
			if ( '' !== $value ) {
				$html .= '<tr><th scope="row">' . esc_html( Messages::field_label( $field ) ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
			}
		}
		if ( $photo_id ) {
			$html .= '<tr><th scope="row">' . esc_html( Messages::field_label( 'photo' ) ) . '</th><td>' . self::photo_preview( $photo_id ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/** @return array<string,array<string,string>> categoria => [id sottocategoria => nome] */
	/**
	 * Provenienza e spedizione (regolamento art. 4). Le domande specifiche e quelle sull'importazione compaiono
	 * solo quando servono: lo decide ita-entry.js mentre l'azienda compila, e lo stesso calcolo qui per chi non ha JavaScript.
	 */
	private static function provenance_fields( array $values, array $errors, array $rules ): string {
		$check = Validator::entry( $values, $rules, false, false );
		$sub   = (int) ( $check['clean']['subcategory_id'] ?? 0 );
		$cons  = (string) ( $rules['constraints'][ $sub ] ?? '' );
		$elig  = $check['eligibility'];

		$html  = Form::select( 'country_production', Data::product_countries(), $values, $errors );
		$html .= self::wrap( Form::yes_no( 'contains_animal', $values, $errors ), 'check_animal' !== $cons );
		$html .= self::wrap( Form::yes_no( 'contains_plant', $values, $errors ), 'check_plant' !== $cons );
		$html .= '<div id="ita-art4" class="ita-art4" role="note"' . ( $elig['needs_eu_import'] ? '' : ' hidden' ) . '>' . self::art4_text( $elig ) . '</div>';
		$eu    = Form::yes_no( 'eu_import_confirmed', $values, $errors )
			. Form::yes_no( 'eu_ship_confirmed', $values, $errors )
			. Form::select( 'ship_from_country', Data::product_countries(), $values, $errors );
		$html .= '<div id="ita-eu-questions"' . ( $elig['needs_eu_import'] ? '' : ' hidden' ) . '>' . $eu . '</div>';

		// Dati per ita-entry.js: vincolo di ogni sottocategoria mostrata (nella lingua di chi naviga) e Paesi.
		$map = array();
		foreach ( self::category_options() as $group ) {
			foreach ( array_keys( $group ) as $id ) {
				$term = get_term( (int) $id, Data::TAX );
				if ( $term instanceof \WP_Term ) {
					$type = Data::term_constraint( $term );
					if ( '' !== $type ) {
						$map[ (string) $id ] = $type;
					}
				}
			}
		}
		wp_enqueue_script( 'ita-entry' );
		wp_add_inline_script(
			'ita-entry',
			'window.itaEntry = ' . wp_json_encode(
				array(
					'constraints' => $map,
					'eu'          => $rules['eu_countries'],
					'animal'      => $rules['direct_animal_countries'],
					'plant'       => $rules['direct_plant_countries'],
					'blocked'     => $rules['blocked_countries'],
					'texts'       => array(
						'animal'  => self::art4_text( array( 'type' => 'animal', 'blocked' => false ) ),
						'plant'   => self::art4_text( array( 'type' => 'plant', 'blocked' => false ) ),
						'blocked' => self::art4_text( array( 'type' => '', 'blocked' => true ) ),
					),
				)
			) . ';',
			'before'
		);
		return $html;
	}

	/** Avvolge una riga del modulo in un contenitore che si può nascondere. */
	private static function wrap( string $row, bool $hidden ): string {
		return '<div class="ita-cond"' . ( $hidden ? ' hidden' : '' ) . '>' . $row . '</div>';
	}

	/** Avviso sulle condizioni di partecipazione (regolamento art. 4), con link al regolamento se la pagina esiste. */
	public static function art4_text( array $eligibility ): string {
		if ( ! empty( $eligibility['blocked'] ) ) {
			$why = __( 'Il Paese di produzione è tra quelli per cui ITA accetta prodotti solo a determinate condizioni.', 'ita-entries' );
		} elseif ( 'plant' === ( $eligibility['type'] ?? '' ) ) {
			$why = __( 'Questo prodotto contiene vegetali soggetti a controlli fitosanitari ed è prodotto fuori dall\'Unione europea, in un Paese per cui non valgono le stesse regole.', 'ita-entries' );
		} else {
			$why = __( 'Questo prodotto è di origine animale ed è prodotto fuori dall\'Unione europea, in un Paese per cui non valgono le stesse regole sanitarie.', 'ita-entries' );
		}
		$rules_url = Data::page_url( array( 'regolamento', 'rules' ) );
		$article   = '' !== $rules_url
			? '<a href="' . esc_url( $rules_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'regolamento, art. 4', 'ita-entries' ) . '</a>'
			: esc_html__( 'regolamento, art. 4', 'ita-entries' );
		return '<p><strong>' . esc_html__( 'Partecipazione solo a determinate condizioni', 'ita-entries' ) . '</strong> (' . $article . ')</p>'
			. '<p>' . esc_html( $why ) . ' ' . esc_html__( 'Può partecipare solo se è già regolarmente in vendita nell\'Unione europea e il campione viene spedito da un operatore che si trova nell\'UE.', 'ita-entries' ) . '</p>'
			. '<p>' . esc_html__( 'Verificare che il prodotto possa entrare nell\'UE e preparare i documenti sanitari, veterinari, fitosanitari o doganali è responsabilità del partecipante. ITA non risponde di blocchi, rifiuti, sequestri, ritardi o mancato sdoganamento dei campioni.', 'ita-entries' ) . '</p>';
	}

	private static function category_options(): array {
		$terms = Data::sorted_terms(); // ordine dell'elenco ufficiale
		$parents = array();
		foreach ( $terms as $term ) {
			if ( ! $term->parent ) {
				$parents[ $term->term_id ] = $term->name;
			}
		}
		$options = array();
		foreach ( $terms as $term ) {
			if ( $term->parent && isset( $parents[ $term->parent ] ) ) {
				$options[ $parents[ $term->parent ] ][ (string) $term->term_id ] = $term->name;
			}
		}
		return $options;
	}

	/** Cosa manca per poter confermare il prodotto e se può partecipare. */
	private static function summary( array $values, array $rules, bool $has_photo ): string {
		$result = Validator::entry( $values, $rules, true, $has_photo );
		$html   = '';
		$notice = Messages::eligibility_notice( $result['eligibility'] );
		if ( '' !== $notice ) {
			$html .= '<p class="ita-error" role="alert">' . esc_html( $notice ) . '</p>';
		}
		if ( $result['errors'] ) {
			$labels = array_map( array( Messages::class, 'field_label' ), array_keys( $result['errors'] ) );
			$html  .= '<p class="ita-hint">' . esc_html__( 'Da completare prima della conferma:', 'ita-entries' ) . ' ' . esc_html( implode( ', ', $labels ) ) . '.</p>';
		} else {
			$html .= '<p class="ita-notice">' . esc_html__( 'La scheda è completa.', 'ita-entries' ) . '</p>';
		}
		return $html;
	}
}
