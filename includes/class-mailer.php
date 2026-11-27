<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Email di ITA: verifica dell'indirizzo, iscrizione confermata, promemoria bozze, e il blocco ITA
 * dentro l'email WooCommerce "Ordine completato". Stesso modello grafico delle email WooCommerce,
 * mittente noreply@ con risposte a info@, lingua scelta dall'azienda in registrazione.
 */
final class Mailer {

	private const VERIFY_DAYS = 7;

	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'handle_verify_link' ), 5 );
		add_action( 'template_redirect', array( self::class, 'handle_resend' ), 6 );
		add_filter( 'woocommerce_email_headers', array( self::class, 'wc_reply_to' ), 10, 4 );
		add_action( 'woocommerce_email_before_order_table', array( self::class, 'wc_completed_block' ), 10, 4 );
	}

	// ---- Mittente ----

	public static function from_address(): string {
		return (string) apply_filters( 'ita_entries_mail_from', 'noreply@itasteawards.com' );
	}

	public static function reply_to(): string {
		return (string) apply_filters( 'ita_entries_mail_reply_to', 'info@itasteawards.com' );
	}

	private static function sender_name(): string {
		return 'International Taste Awards';
	}

	/** Alle email WooCommerce per le aziende si aggiunge "Rispondi a: info@", visto che il mittente è noreply@. */
	public static function wc_reply_to( $headers, $email_id, $object = null, $email = null ) {
		if ( is_string( $email_id ) && 0 === strpos( $email_id, 'customer_' ) && false === stripos( (string) $headers, 'Reply-to' ) ) {
			$headers .= 'Reply-To: ' . self::sender_name() . ' <' . self::reply_to() . ">\r\n";
		}
		return $headers;
	}

	// ---- Lingua ----

	public static function user_language( int $user_id ): string {
		return 'en' === get_user_meta( $user_id, 'ita_language', true ) ? 'en' : 'it';
	}

	/** Esegue $build nella lingua dell'azienda: testi del plugin (WPML/.mo) e date. */
	private static function in_language( string $lang, callable $build ) {
		$locale   = 'en' === $lang ? 'en_US' : 'it_IT';
		$switched = switch_to_locale( $locale );
		$current  = apply_filters( 'wpml_current_language', null );
		do_action( 'wpml_switch_language', $lang );
		try {
			return $build();
		} finally {
			do_action( 'wpml_switch_language', $current );
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	// ---- Invio ----

	/** Avvolge il testo nel modello delle email WooCommerce (logo e colori impostati in WooCommerce → Email). */
	private static function wrap( string $heading, string $body ): string {
		if ( function_exists( 'WC' ) && WC() ) {
			$mailer = WC()->mailer();
			$html   = $mailer->wrap_message( $heading, $body );
			if ( class_exists( '\WC_Email' ) ) {
				$html = ( new \WC_Email() )->style_inline( $html );
			}
			return $html;
		}
		return '<h2>' . esc_html( $heading ) . '</h2>' . $body;
	}

	private static function send( string $to, string $subject, string $heading, string $body ): bool {
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . self::sender_name() . ' <' . self::from_address() . '>',
			'Reply-To: ' . self::sender_name() . ' <' . self::reply_to() . '>',
		);
		return wp_mail( $to, $subject, self::wrap( $heading, $body ), $headers );
	}

	/** Pulsante con i colori impostati in WooCommerce → Impostazioni → Email (unica fonte dei colori delle email). */
	private static function button( string $url, string $label ): string {
		$bg   = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color' ) );
		$text = sanitize_hex_color( (string) get_option( 'woocommerce_email_body_background_color' ) ); // testo chiaro sul colore principale
		$css  = 'display:inline-block;padding:12px 24px;text-decoration:none;font-weight:600;border-radius:4px;'
			. ( $bg ? 'background:' . $bg . ';' : '' ) . ( $text ? 'color:' . $text . ';' : '' );
		return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</a></p>';
	}

	private static function signature(): string {
		return '<p>' . esc_html__( 'Il team di International Taste Awards', 'ita-entries' ) . '</p>';
	}

	private static function m( int $user_id, string $key ): string {
		return (string) get_user_meta( $user_id, 'ita_' . $key, true );
	}

	private static function greeting( int $user_id ): string {
		$name = self::m( $user_id, 'referent_name' );
		/* translators: %s: nome del referente */
		return '<p>' . esc_html( '' !== $name ? sprintf( __( 'Ciao %s,', 'ita-entries' ), $name ) : __( 'Ciao,', 'ita-entries' ) ) . '</p>';
	}

	private static function date_label( \DateTimeImmutable $date ): string {
		return Data::date_words( $date->getTimestamp() );
	}

	// ---- 1. Verifica dell'indirizzo email ----

	/** Indirizzo da confermare: chi si è registrato prima di questa funzione (meta assente) conta come verificato. */
	public static function is_verified( int $user_id ): bool {
		return '0' !== get_user_meta( $user_id, 'ita_email_verified', true );
	}

	public static function send_verification( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$token = wp_generate_password( 32, false, false );
		update_user_meta( $user_id, 'ita_email_verified', '0' );
		update_user_meta( $user_id, 'ita_verify_hash', hash( 'sha256', $token ) );
		update_user_meta( $user_id, 'ita_verify_expires', time() + self::VERIFY_DAYS * DAY_IN_SECONDS );
		$url = add_query_arg( array( 'ita_verify' => $user_id, 'key' => $token ), Data::account_url() );

		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $url ): bool {
				$year    = Data::edition_year();
				/* translators: %d: anno dell'edizione */
				$subject = sprintf( __( 'Conferma il tuo indirizzo email – ITA %d', 'ita-entries' ), $year );
				$body    = self::greeting( $user_id );
				/* translators: 1: ragione sociale, 2: anno dell'edizione */
				$body   .= '<p>' . esc_html( sprintf( __( 'grazie per aver registrato %1$s a International Taste Awards %2$d.', 'ita-entries' ), self::m( $user_id, 'company_name' ), $year ) ) . '</p>';
				$body   .= '<p>' . esc_html__( 'Per completare la registrazione, conferma il tuo indirizzo email:', 'ita-entries' ) . '</p>';
				$body   .= self::button( $url, __( 'Conferma indirizzo email', 'ita-entries' ) );
				/* translators: %d: giorni di validità del link */
				$body   .= '<p>' . esc_html( sprintf( __( 'Il link vale %d giorni. Finché l\'indirizzo non è confermato puoi preparare le schede dei prodotti, ma non confermarle.', 'ita-entries' ), self::VERIFY_DAYS ) ) . '</p>';
				$body   .= '<p>' . esc_html__( 'Se non hai fatto tu questa registrazione, ignora questa email.', 'ita-entries' ) . '</p>';
				$body   .= self::signature();
				return self::send( $user->user_email, $subject, __( 'Conferma il tuo indirizzo email', 'ita-entries' ), $body );
			}
		);
	}

	/** Link dell'email: ?ita_verify=<id>&key=<token>. Funziona anche senza aver fatto l'accesso. */
	public static function handle_verify_link(): void {
		if ( ! isset( $_GET['ita_verify'], $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- il token è la verifica
			return;
		}
		$user_id = absint( $_GET['ita_verify'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$key     = sanitize_text_field( wp_unslash( $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$hash    = (string) get_user_meta( $user_id, 'ita_verify_hash', true );
		$expires = (int) get_user_meta( $user_id, 'ita_verify_expires', true );

		if ( self::is_verified( $user_id ) && '' === $hash ) {
			$notice = 'verify_already';
		} elseif ( '' !== $hash && hash_equals( $hash, hash( 'sha256', $key ) ) && time() <= $expires ) {
			update_user_meta( $user_id, 'ita_email_verified', '1' );
			update_user_meta( $user_id, 'ita_email_verified_at', gmdate( 'c' ) );
			delete_user_meta( $user_id, 'ita_verify_hash' );
			delete_user_meta( $user_id, 'ita_verify_expires' );
			$notice = 'verified';
		} else {
			$notice = 'verify_invalid';
		}
		// Messaggio nell'indirizzo, non nella sessione WooCommerce: chi clicca dall'email spesso non ha fatto l'accesso.
		wp_safe_redirect( add_query_arg( 'ita_notice', $notice, Data::account_url() ) );
		exit;
	}

	/** Pulsante "Invia di nuovo l'email": al massimo una volta ogni 2 minuti. */
	public static function handle_resend(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'resend_verification' !== ( $_POST['ita_action'] ?? '' ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$nonce = isset( $_POST['ita_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_resend_verification' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$user_id = get_current_user_id();
		$lock    = 'ita_resend_' . $user_id;
		if ( ! self::is_verified( $user_id ) && ! get_transient( $lock ) ) {
			self::send_verification( $user_id );
			set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		}
		$back = wp_get_referer() ? wp_get_referer() : Data::account_url();
		wp_safe_redirect( add_query_arg( 'ita_notice', 'verify_resent', remove_query_arg( 'ita_notice', $back ) ) );
		exit;
	}

	/** Avviso nell'area riservata per chi non ha ancora confermato l'indirizzo. Vuoto se confermato. */
	public static function unverified_notice(): string {
		$user_id = get_current_user_id();
		if ( ! $user_id || self::is_verified( $user_id ) ) {
			return '';
		}
		$user = wp_get_current_user();
		return '<div class="ita-notice"><p>'
			/* translators: %s: indirizzo email */
			. esc_html( sprintf( __( 'Conferma il tuo indirizzo email: ti abbiamo scritto a %s. Finché non è confermato puoi preparare le bozze, ma non confermare i prodotti.', 'ita-entries' ), $user->user_email ) )
			. '</p><form method="post" class="ita-inline-form"><input type="hidden" name="ita_action" value="resend_verification">'
			. wp_nonce_field( 'ita_resend_verification', 'ita_nonce', true, false )
			. '<button type="submit" class="ita-link-button">' . esc_html__( 'Invia di nuovo l\'email', 'ita-entries' ) . '</button></form></div>';
	}

	// ---- 2. Iscrizione confermata ----

	/** Elenco dei prodotti e prossimi passi: usato sia nell'email ITA sia dentro "Ordine completato". */
	private static function confirmed_block( int $user_id, array $entry_ids, bool $plain, int $paid_cents = -1 ): string {
		$items    = array();
		$has_free = false;
		foreach ( $entry_ids as $id ) {
			$id   = (int) $id;
			$line = get_the_title( $id );
			$cat  = Data::category_label( (int) get_post_meta( $id, 'ita_subcategory_id', true ) );
			if ( '' !== $cat ) {
				$line .= ' – ' . $cat;
			}
			if ( get_post_meta( $id, 'ita_free', true ) ) {
				$line    .= ' (' . __( 'gratuito', 'ita-entries' ) . ')';
				$has_free = true;
			}
			$items[] = $line;
		}
		/* translators: %s: importo */
		$paid_cents = $paid_cents >= 0 ? $paid_cents : (int) get_user_meta( $user_id, 'ita_paid_cents', true );
		$paid  = sprintf( __( 'Totale versato finora: %s (IVA esclusa).', 'ita-entries' ), Messages::money( $paid_cents ) );
		/* translators: %s: data */
		$next  = sprintf( __( 'ITA ti assegnerà una finestra di spedizione per ogni campione e ti scriverà con le istruzioni. Il campione deve arrivare entro il %s.', 'ita-entries' ), self::date_label( Data::final_sample_deadline() ) );
		if ( $has_free ) {
			/* translators: %s: data */
			$next .= ' ' . sprintf( __( 'Per il prodotto gratuito la scadenza è il %s.', 'ita-entries' ), self::date_label( Data::free_sample_deadline() ) );
		}
		/* translators: %d: anno dell'edizione */
		$intro = sprintf( __( 'l\'iscrizione di questi prodotti a International Taste Awards %d è confermata:', 'ita-entries' ), Data::edition_year() );

		if ( $plain ) {
			return $intro . "\n- " . implode( "\n- ", $items ) . "\n\n" . $paid . "\n\n" . __( 'Prossimi passi.', 'ita-entries' ) . ' ' . $next . "\n\n";
		}
		$html  = '<p>' . esc_html( $intro ) . '</p><ul>';
		foreach ( $items as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}
		$html .= '</ul><p>' . esc_html( $paid ) . '</p>';
		$html .= '<p><strong>' . esc_html__( 'Prossimi passi.', 'ita-entries' ) . '</strong> ' . esc_html( $next ) . '</p>';
		return $html;
	}

	/** Conferma senza pagamento (importo zero): non c'è un ordine WooCommerce, quindi scrive ITA. */
	public static function send_confirmed( int $user_id, array $entry_ids ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user || ! $entry_ids ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_ids ): bool {
				$count = count( $entry_ids );
				/* translators: 1: numero di prodotti, 2: anno dell'edizione */
				$subject = sprintf( _n( 'Iscrizione confermata: %1$d prodotto – ITA %2$d', 'Iscrizione confermata: %1$d prodotti – ITA %2$d', $count, 'ita-entries' ), $count, Data::edition_year() );
				$body    = self::greeting( $user_id ) . self::confirmed_block( $user_id, $entry_ids, false );
				$body   .= self::button( Data::account_url(), __( 'Vai all\'area riservata', 'ita-entries' ) ) . self::signature();
				return self::send( $user->user_email, $subject, __( 'Iscrizione confermata', 'ita-entries' ), $body );
			}
		);
	}

	/** Pagamento registrato: il blocco ITA entra nell'email WooCommerce "Ordine completato", così l'azienda riceve una sola email. */
	public static function wc_completed_block( $order, $sent_to_admin, $plain_text, $email ): void {
		if ( $sent_to_admin || ! $order instanceof \WC_Order || ! is_object( $email ) || 'customer_completed_order' !== ( $email->id ?? '' ) ) {
			return;
		}
		$ids = $order->get_meta( Orders::META_ENTRIES );
		if ( ! is_array( $ids ) || ! $ids ) {
			return;
		}
		// WooCommerce prepara questa email prima che il pagamento aggiorni il totale versato: lo si calcola dall'ordine.
		$user_id = (int) $order->get_customer_id();
		$paid    = max( (int) get_user_meta( $user_id, 'ita_paid_cents', true ), (int) $order->get_meta( Orders::META_PAID_AFTER ) );
		echo self::confirmed_block( $user_id, $ids, (bool) $plain_text, $paid ); // phpcs:ignore WordPress.Security.EscapeOutput -- testo già escapato
	}

	// ---- Finestra di spedizione assegnata ----

	/** Indirizzo e istruzioni di spedizione, in HTML (a capo rispettati). */
	public static function shipping_html(): string {
		return '<p><strong>' . esc_html__( 'Indirizzo di consegna', 'ita-entries' ) . '</strong><br>' . nl2br( esc_html( Data::shipping_setting( 'address' ) ) ) . '</p>'
			. '<p><strong>' . esc_html__( 'Istruzioni', 'ita-entries' ) . '</strong><br>' . nl2br( esc_html( Data::shipping_setting( 'instructions' ) ) ) . '</p>';
	}

	/** Una sola email per azienda con tutti i prodotti a cui è stata assegnata (o cambiata) la finestra. */
	public static function send_window_assigned( int $user_id, array $entry_ids ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user || ! $entry_ids ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_ids ): bool {
				/* translators: %d: anno dell'edizione */
				$subject = sprintf( __( 'Finestra di spedizione assegnata – ITA %d', 'ita-entries' ), Data::edition_year() );
				$body    = self::greeting( $user_id );
				$body   .= '<p>' . esc_html__( 'ITA ha assegnato la settimana in cui spedire il campione di questi prodotti:', 'ita-entries' ) . '</p><ul>';
				foreach ( $entry_ids as $id ) {
					$id    = (int) $id;
					$body .= '<li><strong>' . esc_html( (string) get_post_meta( $id, 'ita_code', true ) ) . '</strong> – ' . esc_html( get_the_title( $id ) )
						. ': ' . esc_html( Data::window_label( (string) get_post_meta( $id, 'ita_window', true ) ) ) . '</li>';
				}
				$body .= '</ul>';
				$body .= '<p>' . esc_html__( 'Il campione deve arrivare a ITA in quella settimana, dal lunedì al venerdì. Per ogni prodotto servono almeno due confezioni commerciali separate. Vettore, dogana, ritardi e giacenze sono a carico di chi spedisce: la prova di spedizione non vale come consegna.', 'ita-entries' ) . '</p>';
				$body .= self::shipping_html();
				$body .= '<p>' . esc_html__( 'Nell\'area riservata trovi per ogni prodotto il foglio di spedizione da stampare e mettere nel pacco.', 'ita-entries' ) . '</p>';
				$body .= self::button( Data::products_url(), __( 'Vai ai tuoi prodotti', 'ita-entries' ) ) . self::signature();
				return self::send( $user->user_email, $subject, __( 'Finestra di spedizione assegnata', 'ita-entries' ), $body );
			}
		);
	}

	// ---- Arrivo dei campioni ----

	private static function product_line( int $entry_id ): string {
		return trim( (string) get_post_meta( $entry_id, 'ita_code', true ) . ' – ' . get_the_title( $entry_id ), ' –' );
	}

	public static function send_sample_received( int $user_id, int $entry_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_id ): bool {
				/* translators: %s: codice e nome del prodotto */
				$subject = sprintf( __( 'Campione ricevuto: %s', 'ita-entries' ), self::product_line( $entry_id ) );
				$body    = self::greeting( $user_id );
				/* translators: %s: codice e nome del prodotto */
				$body   .= '<p>' . esc_html( sprintf( __( 'abbiamo ricevuto il campione di %s: è integro e conforme, quindi il prodotto è pronto per la valutazione.', 'ita-entries' ), self::product_line( $entry_id ) ) ) . '</p>';
				$body   .= '<p>' . esc_html__( 'Non devi fare altro. Riceverai l\'esito in forma riservata al termine delle valutazioni.', 'ita-entries' ) . '</p>';
				$body   .= self::signature();
				return self::send( $user->user_email, $subject, __( 'Campione ricevuto', 'ita-entries' ), $body );
			}
		);
	}

	public static function send_sample_invalid( int $user_id, int $entry_id, string $reason, string $note ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_id, $reason, $note ): bool {
				/* translators: %s: codice e nome del prodotto */
				$subject = sprintf( __( 'Campione non idoneo: %s', 'ita-entries' ), self::product_line( $entry_id ) );
				$body    = self::greeting( $user_id );
				/* translators: %s: codice e nome del prodotto */
				$body   .= '<p>' . esc_html( sprintf( __( 'il campione di %s non può essere valutato.', 'ita-entries' ), self::product_line( $entry_id ) ) ) . '</p>';
				$body   .= '<p><strong>' . esc_html__( 'Motivo:', 'ita-entries' ) . '</strong> ' . esc_html( Samples::reason_label( $reason ) ) . ( '' !== $note ? '. ' . esc_html( $note ) : '' ) . '</p>';
				/* translators: %s: data */
				$body   .= '<p>' . esc_html( sprintf( __( 'Puoi inviare un nuovo campione: ITA ti assegnerà una nuova settimana di spedizione e ti scriverà. Il campione deve arrivare comunque entro il %s.', 'ita-entries' ), self::date_label( Data::final_sample_deadline() ) ) ) . '</p>';
				$body   .= self::signature();
				return self::send( $user->user_email, $subject, __( 'Campione non idoneo', 'ita-entries' ), $body );
			}
		);
	}

	/** Prodotto escluso da ITA: motivo scritto dal gestore, nella lingua che ha scelto lui (vedi la scheda nel pannello). */
	public static function send_excluded( int $user_id, int $entry_id, string $reason ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_id, $reason ): bool {
				/* translators: %s: codice e nome del prodotto */
				$subject = sprintf( __( 'Prodotto escluso: %s', 'ita-entries' ), self::product_line( $entry_id ) );
				$body    = self::greeting( $user_id );
				/* translators: %s: codice e nome del prodotto */
				$body   .= '<p>' . esc_html( sprintf( __( 'ti informiamo che %s è stato escluso dalla valutazione di International Taste Awards.', 'ita-entries' ), self::product_line( $entry_id ) ) ) . '</p>';
				$body   .= '<p><strong>' . esc_html__( 'Motivo:', 'ita-entries' ) . '</strong><br>' . nl2br( esc_html( $reason ) ) . '</p>';
				/* translators: %s: indirizzo email di ITA */
				$body   .= '<p>' . esc_html( sprintf( __( 'Per qualsiasi chiarimento puoi scriverci a %s.', 'ita-entries' ), 'info@itasteawards.com' ) ) . '</p>';
				$body   .= self::button( Data::products_url(), __( 'Vai ai tuoi prodotti', 'ita-entries' ) ) . self::signature();
				return self::send( $user->user_email, $subject, __( 'Prodotto escluso', 'ita-entries' ), $body );
			}
		);
	}

	public static function send_free_expired( int $user_id, int $entry_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $entry_id ): bool {
				/* translators: %s: codice e nome del prodotto */
				$subject = sprintf( __( 'Gratuità scaduta: %s', 'ita-entries' ), self::product_line( $entry_id ) );
				$body    = self::greeting( $user_id );
				/* translators: 1: codice e nome del prodotto, 2: data */
				$body   .= '<p>' . esc_html( sprintf( __( '%1$s era il tuo prodotto gratuito, ma il campione non è arrivato entro il %2$s: la gratuità è scaduta.', 'ita-entries' ), self::product_line( $entry_id ), self::date_label( Data::free_sample_deadline() ) ) ) . '</p>';
				$body   .= '<p>' . esc_html__( 'Puoi pagare la quota e tenere il prodotto in valutazione, oppure rinunciare. Senza pagamento il prodotto non partecipa. Trovi le due scelte nell\'area riservata, accanto al prodotto.', 'ita-entries' ) . '</p>';
				$body   .= self::button( Data::products_url(), __( 'Vai ai tuoi prodotti', 'ita-entries' ) ) . self::signature();
				return self::send( $user->user_email, $subject, __( 'Gratuità scaduta', 'ita-entries' ), $body );
			}
		);
	}

	// ---- 3. Promemoria bozze (testo pronto; quando e quanto spesso inviarlo è da decidere con Simone) ----

	public static function send_draft_reminder( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$drafts = get_posts(
			array(
				'post_type'   => Data::CPT,
				'author'      => $user_id,
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => 'ita_status', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => 'draft', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( ! $drafts ) {
			return false;
		}
		return (bool) self::in_language(
			self::user_language( $user_id ),
			static function () use ( $user_id, $user, $drafts ): bool {
				$count = count( $drafts );
				$names = implode( ', ', wp_list_pluck( $drafts, 'post_title' ) );
				/* translators: 1: numero di bozze, 2: anno dell'edizione */
				$subject = sprintf( _n( 'Hai %1$d prodotto in bozza – ITA %2$d', 'Hai %1$d prodotti in bozza – ITA %2$d', $count, 'ita-entries' ), $count, Data::edition_year() );
				$body    = self::greeting( $user_id );
				/* translators: 1: ragione sociale, 2: numero di bozze, 3: elenco dei prodotti */
				$body   .= '<p>' . esc_html( sprintf( _n( 'nell\'area riservata di %1$s c\'è %2$d prodotto in bozza non ancora confermato: %3$s.', 'nell\'area riservata di %1$s ci sono %2$d prodotti in bozza non ancora confermati: %3$s.', $count, 'ita-entries' ), self::m( $user_id, 'company_name' ), $count, $names ) ) . '</p>';
				$body   .= '<p>' . esc_html__( 'Le bozze non partecipano finché non le confermi.', 'ita-entries' );
				if ( Data::free_open() ) {
					/* translators: %s: data */
					$body .= ' ' . esc_html( sprintf( __( 'Per avere il primo prodotto gratuito, la conferma deve avvenire entro il %s.', 'ita-entries' ), self::date_label( Data::free_deadline() ) ) );
				}
				$body .= '</p>' . self::button( Data::products_url(), __( 'Vai ai tuoi prodotti', 'ita-entries' ) ) . self::signature();
				return self::send( $user->user_email, $subject, __( 'Prodotti in bozza', 'ita-entries' ), $body );
			}
		);
	}
}
