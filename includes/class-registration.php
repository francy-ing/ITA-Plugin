<?php
declare(strict_types=1);

namespace ITA_Entries;

/** Shortcode [ita_registration]: registrazione dell'azienda (un account per Partita IVA). */
final class Registration {

	/** @var array<string,string> */
	private static array $errors = array();

	/** @var array<string,mixed> */
	private static array $input = array();

	public static function init(): void {
		add_shortcode( 'ita_registration', array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ) );
	}

	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'register_company' !== ( $_POST['ita_action'] ?? '' ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			return;
		}

		$post = wp_unslash( $_POST );
		if ( ! is_array( $post ) ) {
			return;
		}
		$post['__submitted'] = true;
		self::$input         = $post;

		$nonce = isset( $post['ita_nonce'] ) && is_string( $post['ita_nonce'] ) ? $post['ita_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_register_company' ) ) {
			self::$errors['form'] = 'nonce';
			return;
		}
		// Protezione dai bot: campo trappola, tempo minimo, limite per IP, Turnstile (se attivo).
		$age = Guard::form_age( $post );
		if ( ! empty( $post['ita_website'] ) || ( null !== $age && $age < Guard::MIN_SECONDS ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$block = null === $age ? 'nonce' : ( ! Guard::hit( 'register' ) ? 'too_many' : ( ! Guard::turnstile_ok( $post ) ? 'bot_check' : '' ) );
		if ( '' !== $block ) {
			self::$errors = array( 'form' => $block, 'password' => 'password_reenter' );
			return;
		}

		$brackets = array_keys( Data::pricing_config()['tariffs_cents'] ?? array() );
		$country  = isset( $post['country'] ) && is_string( $post['country'] ) ? strtoupper( trim( $post['country'] ) ) : '';
		$result   = Validator::company( $post, $brackets, array_keys( Data::countries() ), Data::address_rules( $country ) );
		$errors   = $result['errors'];
		$c        = $result['clean'];

		if ( ! $errors ) {
			if ( self::vat_taken( $c['vat'] ) ) {
				$errors['vat'] = 'vat_taken';
			}
			if ( email_exists( $c['referent_email'] ) ) {
				$errors['referent_email'] = 'email_taken';
			}
		}
		if ( $errors ) {
			// La password non torna mai nel modulo: se era giusta, va solo reinserita.
			if ( ! isset( $errors['password'] ) && ! isset( $errors['password_confirm'] ) ) {
				$errors['password'] = 'password_reenter';
			}
			self::$errors = $errors;
			return;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => 'ita_' . strtolower( wp_generate_password( 10, false, false ) ),
				'user_email'   => $c['referent_email'],
				'user_pass'    => $c['password'],
				'display_name' => $c['company_name'],
				'role'         => Data::ROLE,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			self::$errors['form'] = 'account_failed';
			return;
		}

		foreach ( Data::COMPANY_META as $key ) {
			$value = $c[ $key ] ?? '';
			update_user_meta( $user_id, 'ita_' . $key, is_bool( $value ) ? ( $value ? '1' : '0' ) : $value );
		}
		$now = gmdate( 'c' );
		update_user_meta( $user_id, 'ita_account_status', 'ordinary' );
		update_user_meta( $user_id, 'ita_paid_cents', 0 );
		update_user_meta( $user_id, 'ita_edition_year', Data::edition_year() );
		update_user_meta( $user_id, 'ita_consent_rules_at', $now );
		update_user_meta( $user_id, 'ita_consent_clauses_at', $now );
		Rules::record( (int) $user_id, 'rules', 'registration' );
		Rules::record( (int) $user_id, 'clauses', 'registration' );
		update_user_meta( $user_id, 'ita_consent_privacy_at', $now );
		update_user_meta( $user_id, 'ita_consent_marketing', $c['consent_marketing'] ? $now : '' );

		Mailer::send_verification( (int) $user_id );

		// Accesso automatico: l'azienda arriva nella sua area riservata con il messaggio di conferma.
		wp_set_current_user( (int) $user_id );
		wp_set_auth_cookie( (int) $user_id, false, is_ssl() );
		$area = Data::account_url();
		wp_safe_redirect( '' !== $area ? add_query_arg( 'ita_notice', 'registered', $area ) : wp_login_url() );
		exit;
	}

	/** Riepilogo degli errori in cima al modulo, con un link a ogni campo da correggere. */
	private static function error_summary( array $errors ): string {
		if ( ! $errors ) {
			return '';
		}
		if ( isset( $errors['form'] ) ) {
			return '<div class="ita-error-summary" role="alert" tabindex="-1"><p>' . esc_html( Messages::error( (string) $errors['form'] ) ) . '</p></div>';
		}
		$html = '<div class="ita-error-summary" role="alert" tabindex="-1"><p><strong>' . esc_html__( 'Controlla questi campi:', 'ita-entries' ) . '</strong></p><ul>';
		foreach ( $errors as $field => $code ) {
			$html .= '<li><a href="#ita-' . esc_attr( (string) $field ) . '">' . esc_html( Messages::field_label( (string) $field ) ) . '</a>: ' . esc_html( Messages::error( (string) $code ) ) . '</li>';
		}
		return $html . '</ul></div>';
	}

	/** Link a una pagina del sito, in una nuova scheda per non far perdere i dati già inseriti; senza pagina resta solo il testo. */
	private static function page_link( array $slugs, string $text ): string {
		$url = Data::page_url( $slugs );
		if ( '' === $url ) {
			return esc_html( $text );
		}
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
	}

	private static function vat_taken( string $vat ): bool {
		$found = get_users(
			array(
				'meta_key'   => 'ita_vat', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => $vat, // phpcs:ignore WordPress.DB.SlowDBQuery
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		return ! empty( $found );
	}

	public static function render(): string {
		wp_enqueue_style( 'ita-forms' );
		if ( is_user_logged_in() ) {
			$html = '<p>' . esc_html__( 'Hai già effettuato l\'accesso.', 'ita-entries' ) . '</p>';
			$area = Data::account_url();
			if ( '' !== $area ) {
				$html .= '<p><a class="fusion-button button-default button-flat button-medium" href="' . esc_url( $area ) . '">' . esc_html__( 'Vai alla tua area riservata', 'ita-entries' ) . '</a></p>';
			}
			return $html;
		}
		wp_enqueue_script( 'ita-registration' );
		wp_add_inline_script( 'ita-registration', 'window.itaLocale = ' . wp_json_encode( Data::locale_for_js() ) . ';', 'before' );
		wp_add_inline_script(
			'ita-registration',
			'window.itaPassword = ' . wp_json_encode(
				array(
					'length'   => __( 'Almeno 12 caratteri', 'ita-entries' ),
					'spaces'   => __( 'Senza spazi', 'ita-entries' ),
					'variety'  => __( 'Non troppo semplice (almeno 5 caratteri diversi)', 'ita-entries' ),
					'email'    => __( 'Non contiene la tua email', 'ita-entries' ),
					'match'    => __( 'Le due password coincidono', 'ita-entries' ),
					'mismatch' => __( 'Le due password non coincidono', 'ita-entries' ),
					'show'     => __( 'Mostra password', 'ita-entries' ),
					'fix'      => __( 'La password non soddisfa ancora tutti i requisiti.', 'ita-entries' ),
					'summary'  => __( 'Controlla questi campi:', 'ita-entries' ),
					'required' => Messages::error( 'required' ),
					'consent'  => Messages::error( 'consent_required' ),
					'mismatchShort' => Messages::error( 'password_mismatch' ),
					'consents'      => array(
						'consent_rules'   => Messages::field_label( 'consent_rules' ),
						'consent_clauses' => Messages::field_label( 'consent_clauses' ),
						'consent_privacy' => Messages::field_label( 'consent_privacy' ),
					),
				)
			) . ';',
			'before'
		);

		$v      = self::$input;
		$e      = self::$errors;
		$brackets = array();
		foreach ( array_keys( Data::pricing_config()['tariffs_cents'] ?? array() ) as $code ) {
			$brackets[ $code ] = Messages::bracket_label( $code );
		}
		$default_lang = 0 === strpos( get_locale(), 'it' ) ? 'it' : 'en';

		// action con #ita-registration: se ci sono errori la pagina torna al modulo, non in cima.
		$html = '<form method="post" action="#ita-registration" id="ita-registration" class="ita-form" data-ita="registration" novalidate>';
		$html .= self::error_summary( $e );
		$html .= '<input type="hidden" name="ita_action" value="register_company">';
		$html .= wp_nonce_field( 'ita_register_company', 'ita_nonce', true, false );
		$html .= Guard::stamp_field();
		$html .= '<div class="ita-hp" aria-hidden="true"><label>Website <input type="text" name="ita_website" tabindex="-1" autocomplete="off"></label></div>';

		$html .= '<fieldset><legend>' . esc_html__( 'Azienda', 'ita-entries' ) . '</legend>';
		$html .= Form::text( 'company_name', $v, $e, array( 'required' => true, 'maxlength' => 120 ) );
		$html .= Form::select( 'country', Data::countries(), $v, $e, array( 'required' => true ) );
		$html .= Form::text( 'vat', $v, $e, array( 'required' => true, 'hint' => __( 'Per le aziende italiane: 11 cifre, anche con il prefisso IT.', 'ita-entries' ) ) );
		$html .= Form::text( 'address', $v, $e, array( 'required' => true, 'hint' => __( 'Via e numero civico.', 'ita-entries' ) ) );
		$html .= Form::text( 'city', $v, $e, array( 'required' => true ) );
		$html .= Form::state( 'state', $v, $e );
		$html .= Form::text( 'zip', $v, $e, array( 'required' => true ) );
		$html .= Form::select( 'revenue_bracket', $brackets, $v, $e, array( 'required' => true, 'hint' => __( 'Fatturato complessivo dell\'impresa nell\'ultimo esercizio chiuso: determina la tariffa per prodotto e vale per tutta l\'edizione. Per fatturati in altre valute si usa il cambio medio annuale della Banca d\'Italia, con una tolleranza del 5% a tuo favore. ITA può chiedere documentazione a supporto.', 'ita-entries' ) ) );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Fatturazione', 'ita-entries' ) . '</legend>';
		$html .= Form::checkbox( 'billing_same', __( 'Come l\'indirizzo della sede', 'ita-entries' ), $v, $e, true );
		$html .= '<div id="ita-billing-fields">';
		$html .= Form::text( 'billing_address', $v, $e );
		$html .= Form::text( 'billing_city', $v, $e );
		$html .= Form::state( 'billing_state', $v, $e );
		$html .= Form::text( 'billing_zip', $v, $e );
		$html .= '</div>';
		$only_it = array( 'data-ita-only' => 'IT' );
		$html   .= Form::text( 'pec', $v, $e, array( 'type' => 'email', 'attrs' => $only_it, 'hint' => __( 'Serve la PEC oppure il codice destinatario.', 'ita-entries' ) ) );
		$html   .= Form::text( 'sdi_code', $v, $e, array( 'maxlength' => 7, 'attrs' => $only_it ) );
		$html   .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Referente e accesso', 'ita-entries' ) . '</legend>';
		$html .= Form::text( 'referent_name', $v, $e, array( 'required' => true, 'autocomplete' => 'name' ) );
		$html .= Form::text( 'referent_email', $v, $e, array( 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'hint' => __( 'Con questa email accederai al tuo account.', 'ita-entries' ) ) );
		$html .= Form::text( 'referent_phone', $v, $e, array( 'type' => 'tel', 'required' => true, 'autocomplete' => 'tel' ) );
		$html .= Form::select(
			'language',
			array(
				'it' => Messages::language_label( 'it' ),
				'en' => Messages::language_label( 'en' ),
			),
			$v,
			$e,
			array( 'required' => true, 'default' => $default_lang )
		);
		$html .= Form::text( 'password', $v, $e, array( 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => __( 'Almeno 12 caratteri, senza spazi, non troppo semplice e senza la tua email.', 'ita-entries' ) ) );
		$html .= Form::text( 'password_confirm', $v, $e, array( 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password' ) );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html__( 'Accettazioni', 'ita-entries' ) . '</legend>';
		$privacy_link = self::page_link( array( 'privacy', 'privacy-policy' ), __( 'informativa sulla privacy', 'ita-entries' ) );
		// Testi richiesti da Simone (14 nov 2026): due spunte separate, obbligatorie, non preselezionate.
		$html .= Form::checkbox( 'consent_rules', Rules::rules_text(), $v, $e, false, true );
		$html .= Form::checkbox( 'consent_clauses', Rules::clauses_text(), $v, $e, false, true );
		/* translators: %s: link all'informativa privacy */
		$html .= Form::checkbox( 'consent_privacy', sprintf( __( 'Ho letto l\'%s (obbligatorio)', 'ita-entries' ), $privacy_link ), $v, $e, false, true );
		$html .= Form::checkbox( 'consent_marketing', __( 'Acconsento a ricevere newsletter e comunicazioni promozionali (facoltativo)', 'ita-entries' ), $v, $e );
		$html .= '</fieldset>';

		$login = Data::account_url();
		$login = '' !== $login ? $login : wp_login_url();
		$html .= Guard::turnstile_widget();
		$html .= Form::button( __( 'Crea account', 'ita-entries' ) ) . '</form>';
		return $html . '<p class="ita-hint">' . esc_html__( 'Hai già un account?', 'ita-entries' ) . ' <a href="' . esc_url( $login ) . '">' . esc_html__( 'Accedi', 'ita-entries' ) . '</a></p>';
	}
}
