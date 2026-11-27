<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Protezione dai bot del modulo di registrazione delle aziende. Tre livelli:
 * 1. tempo minimo di compilazione (un timbro firmato nel modulo: chi invia in meno di 3 secondi è un programma);
 * 2. limite di tentativi per indirizzo IP (10 invii all'ora, contati anche quelli con errori);
 * 3. Cloudflare Turnstile, facoltativo: si attiva da Impostazioni inserendo le due chiavi del sito.
 * Il campo trappola nascosto e il nonce restano in Registration.
 * Le funzioni senza WordPress (timbro) sono provate in tests/test-guard.php.
 */
final class Guard {

	public const OPTION       = 'ita_entries_turnstile';
	public const MIN_SECONDS  = 3;
	public const MAX_ATTEMPTS = 10;
	public const PERIOD       = 3600;

	private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
	private const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

	// ---- Timbro del modulo (senza WordPress) ----

	public static function stamp_value( int $time, string $key ): string {
		return $time . '.' . substr( hash_hmac( 'sha256', (string) $time, $key ), 0, 20 );
	}

	/** Secondi passati da quando il modulo è stato mostrato; null se il timbro manca o è stato alterato. */
	public static function stamp_age( string $value, string $key, int $now ): ?int {
		if ( ! preg_match( '/^(\d{9,11})\.[0-9a-f]{20}$/', $value, $m ) ) {
			return null;
		}
		$time = (int) $m[1];
		if ( ! hash_equals( self::stamp_value( $time, $key ), $value ) || $time > $now ) {
			return null;
		}
		return $now - $time;
	}

	// ---- Con WordPress ----

	private static function stamp_key(): string {
		return wp_salt( 'nonce' ) . 'ita-form-stamp';
	}

	public static function stamp_field(): string {
		return '<input type="hidden" name="ita_t" value="' . esc_attr( self::stamp_value( time(), self::stamp_key() ) ) . '">';
	}

	/** @param array<string,mixed> $post */
	public static function form_age( array $post ): ?int {
		$value = isset( $post['ita_t'] ) && is_string( $post['ita_t'] ) ? $post['ita_t'] : '';
		return self::stamp_age( $value, self::stamp_key(), time() );
	}

	public static function ip(): string {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/** Conta un tentativo per questo IP; false se ha superato il limite nell'ultima ora. */
	public static function hit( string $action ): bool {
		$key   = 'ita_rl_' . md5( $action . '|' . self::ip() );
		$now   = time();
		$state = get_transient( $key );
		if ( ! is_array( $state ) || (int) ( $state['until'] ?? 0 ) <= $now ) {
			$state = array( 'n' => 0, 'until' => $now + self::PERIOD );
		}
		++$state['n'];
		set_transient( $key, $state, max( 1, (int) $state['until'] - $now ) );
		return $state['n'] <= self::MAX_ATTEMPTS;
	}

	// ---- Cloudflare Turnstile ----

	/** @return array{site:string,secret:string} */
	public static function keys(): array {
		$stored = get_option( self::OPTION );
		return array(
			'site'   => is_array( $stored ) ? (string) ( $stored['site'] ?? '' ) : '',
			'secret' => is_array( $stored ) ? (string) ( $stored['secret'] ?? '' ) : '',
		);
	}

	public static function turnstile_enabled(): bool {
		$k = self::keys();
		return '' !== $k['site'] && '' !== $k['secret'];
	}

	public static function turnstile_widget(): string {
		if ( ! self::turnstile_enabled() ) {
			return '';
		}
		wp_enqueue_script( 'cf-turnstile', self::SCRIPT_URL, array(), null, array( 'strategy' => 'async', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- script di Cloudflare, versione gestita da loro
		$lang = 0 === strpos( determine_locale(), 'it' ) ? 'it' : 'en';
		return '<div class="ita-field ita-bot-check"><div class="cf-turnstile" data-sitekey="' . esc_attr( self::keys()['site'] ) . '" data-language="' . esc_attr( $lang ) . '" data-theme="light"></div></div>';
	}

	/**
	 * Verifica il controllo Turnstile. Se Cloudflare non risponde, il modulo passa lo stesso
	 * (meglio non bloccare un'azienda vera): restano gli altri controlli e il limite per IP.
	 *
	 * @param array<string,mixed> $post
	 */
	public static function turnstile_ok( array $post ): bool {
		if ( ! self::turnstile_enabled() ) {
			return true;
		}
		$token = isset( $post['cf-turnstile-response'] ) && is_string( $post['cf-turnstile-response'] ) ? $post['cf-turnstile-response'] : '';
		if ( '' === $token ) {
			return false;
		}
		$response = wp_remote_post(
			self::VERIFY_URL,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => self::keys()['secret'],
					'response' => $token,
					'remoteip' => self::ip(),
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return true;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) && ! empty( $body['success'] );
	}

	// ---- Impostazioni ----

	public static function settings_rows(): void {
		$k = self::keys();
		echo '<h2>' . esc_html__( 'Protezione dai bot (Cloudflare Turnstile)', 'ita-entries' ) . '</h2>';
		echo '<p>' . esc_html__( 'Il modulo di registrazione ha già un campo trappola, un tempo minimo di compilazione e un limite di 10 tentativi all\'ora per connessione. Con le due chiavi di Cloudflare Turnstile si aggiunge un controllo automatico, quasi sempre invisibile, senza immagini da riconoscere. Senza chiavi il controllo è spento.', 'ita-entries' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Stato', 'ita-entries' ) . '</th><td><strong>' . ( self::turnstile_enabled() ? esc_html__( 'Attivo', 'ita-entries' ) : esc_html__( 'Spento', 'ita-entries' ) ) . '</strong></td></tr>';
		echo '<tr><th scope="row"><label for="ita-ts-site">' . esc_html__( 'Chiave del sito (site key)', 'ita-entries' ) . '</label></th><td><input type="text" class="regular-text" name="turnstile[site]" id="ita-ts-site" value="' . esc_attr( $k['site'] ) . '" autocomplete="off"></td></tr>';
		echo '<tr><th scope="row"><label for="ita-ts-secret">' . esc_html__( 'Chiave segreta (secret key)', 'ita-entries' ) . '</label></th><td><input type="password" class="regular-text" name="turnstile[secret]" id="ita-ts-secret" value="" autocomplete="new-password">';
		echo '<p class="description">' . ( '' !== $k['secret'] ? esc_html__( 'Già salvata: lascia vuoto per mantenerla.', 'ita-entries' ) : esc_html__( 'Non ancora inserita.', 'ita-entries' ) ) . '</p>';
		echo '<label><input type="checkbox" name="turnstile[remove]" value="1"> ' . esc_html__( 'Togli le chiavi e spegni il controllo', 'ita-entries' ) . '</label></td></tr>';
		echo '</table>';
	}

	/** @param array<string,mixed> $post */
	public static function save_settings( array $post ): void {
		$in = isset( $post['turnstile'] ) && is_array( $post['turnstile'] ) ? $post['turnstile'] : array();
		if ( ! empty( $in['remove'] ) ) {
			delete_option( self::OPTION );
			return;
		}
		$old    = self::keys();
		$site   = isset( $in['site'] ) ? sanitize_text_field( (string) $in['site'] ) : '';
		$secret = isset( $in['secret'] ) ? sanitize_text_field( (string) $in['secret'] ) : '';
		update_option(
			self::OPTION,
			array(
				'site'   => $site,
				'secret' => '' !== $secret ? $secret : $old['secret'],
			),
			false
		);
	}
}
