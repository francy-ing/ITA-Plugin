<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Regolamento con versioni e accettazioni dimostrabili (richiesta di Simone, 14 nov 2026).
 *
 * - Ogni versione pubblicata è una copia fissa del testo della pagina "Regolamento" (italiano e, se c'è,
 *   inglese) con impronta SHA-256: non si modifica e non si cancella.
 * - Ogni accettazione (regolamento, clausole artt. 1341-1342 c.c.) si aggiunge alle precedenti con data e ora,
 *   utente, azienda, P.IVA, versione, lingua, IP e browser.
 * - Una versione può richiedere una nuova accettazione: finché l'azienda non accetta, niente conferme.
 */
final class Rules {

	public const CPT = 'ita_rules_version';

	public const TYPES = array( 'rules', 'clauses' );

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_post_ita_publish_rules', array( self::class, 'publish' ) );
		add_action( 'template_redirect', array( self::class, 'handle_reaccept' ) );
	}

	public static function register(): void {
		register_post_type(
			self::CPT,
			array(
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'query_var'    => false,
				'supports'     => array( 'title' ),
				'label'        => __( 'Versioni del regolamento', 'ita-entries' ),
			)
		);
	}

	// ---- Versioni ----

	public static function current_id(): int {
		$id = (int) get_option( 'ita_rules_current', 0 );
		return $id && self::CPT === get_post_type( $id ) ? $id : 0;
	}

	/** "Versione 1.0 · novembre 2026" (formato del regolamento) oppure vuoto se nessuna versione è pubblicata. */
	public static function label( int $version_id ): string {
		if ( ! $version_id ) {
			return '';
		}
		$date = (string) get_post_meta( $version_id, 'ita_version_date', true );
		/* translators: %s: numero di versione */
		$text = sprintf( __( 'Versione %s', 'ita-entries' ), (string) get_post_meta( $version_id, 'ita_version', true ) );
		return $text . ( $date ? ' · ' . Data::date_words( (int) strtotime( $date . ' 12:00:00' ), 'F Y' ) : '' );
	}

	/** Pagina "Regolamento" nella lingua indicata (o 0). */
	private static function page_id( string $lang ): int {
		$page = get_page_by_path( 'regolamento' );
		if ( ! $page instanceof \WP_Post ) {
			return 0;
		}
		$id = (int) apply_filters( 'wpml_object_id', $page->ID, 'page', false, $lang );
		if ( 'it' === $lang && ! $id ) {
			$id = (int) $page->ID;
		}
		return $id;
	}

	/** @return list<\WP_Post> versioni dalla più recente */
	public static function versions(): array {
		return get_posts( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'DESC' ) );
	}

	/** Pubblica una nuova versione: copia fissa del testo attuale della pagina Regolamento. */
	public static function publish(): void {
		$nonce = isset( $_POST['ita_rules_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_rules_nonce'] ) ) : '';
		if ( ! current_user_can( Data::CAP ) || ! wp_verify_nonce( $nonce, 'ita_publish_rules' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$version  = isset( $_POST['rules_version'] ) ? sanitize_text_field( wp_unslash( $_POST['rules_version'] ) ) : '';
		$date     = isset( $_POST['rules_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rules_date'] ) ) : '';
		$reaccept = ! empty( $_POST['rules_reaccept'] );
		$check    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$back     = add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-settings' ), admin_url( 'edit.php' ) );
		$it_page  = self::page_id( 'it' );

		if ( '' === $version || ! $check || $check->format( 'Y-m-d' ) !== $date || ! $it_page ) {
			wp_safe_redirect( add_query_arg( 'ita_rules', 'error', $back ) . '#ita-rules' );
			exit;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'post_title'  => $version . ' – ' . $date,
			)
		);
		if ( ! is_int( $id ) || $id <= 0 ) {
			wp_safe_redirect( add_query_arg( 'ita_rules', 'error', $back ) . '#ita-rules' );
			exit;
		}
		update_post_meta( $id, 'ita_version', $version );
		update_post_meta( $id, 'ita_version_date', $date );
		update_post_meta( $id, 'ita_reaccept', $reaccept ? '1' : '0' );
		update_post_meta( $id, 'ita_published_by', get_current_user_id() );
		foreach ( array( 'it', 'en' ) as $lang ) {
			$page_id = self::page_id( $lang );
			if ( ! $page_id ) {
				continue;
			}
			$content = (string) get_post_field( 'post_content', $page_id );
			update_post_meta( $id, 'ita_page_' . $lang, $page_id );
			update_post_meta( $id, 'ita_title_' . $lang, get_the_title( $page_id ) );
			update_post_meta( $id, 'ita_content_' . $lang, wp_slash( $content ) );
			update_post_meta( $id, 'ita_hash_' . $lang, hash( 'sha256', $content ) );
		}
		update_option( 'ita_rules_current', $id );
		wp_safe_redirect( add_query_arg( 'ita_rules', 'published', $back ) . '#ita-rules' );
		exit;
	}

	// ---- Accettazioni ----

	private static function lang(): string {
		$lang = apply_filters( 'wpml_current_language', null );
		if ( is_string( $lang ) && '' !== $lang ) {
			return $lang;
		}
		return 0 === strpos( determine_locale(), 'it' ) ? 'it' : 'en';
	}

	/** Registra un'accettazione (si aggiunge, non sostituisce). $context: registration, reaccept, confirmation. */
	public static function record( int $user_id, string $type, string $context ): void {
		$version = self::current_id();
		$lang    = self::lang();
		add_user_meta(
			$user_id,
			'ita_rules_acceptance',
			array(
				'type'         => $type,
				'context'      => $context,
				'at'           => gmdate( 'c' ),
				'local'        => wp_date( 'Y-m-d H:i:s' ) . ' ' . wp_timezone_string(),
				'user_id'      => $user_id,
				'company'      => (string) get_user_meta( $user_id, 'ita_company_name', true ),
				'vat'          => (string) get_user_meta( $user_id, 'ita_vat', true ),
				'version_id'   => $version,
				'version'      => $version ? (string) get_post_meta( $version, 'ita_version', true ) : '',
				'version_date' => $version ? (string) get_post_meta( $version, 'ita_version_date', true ) : '',
				'hash'         => $version ? (string) get_post_meta( $version, 'ita_hash_' . $lang, true ) : '',
				'lang'         => $lang,
				'ip'           => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
			)
		);
	}

	/** @return list<array<string,mixed>> */
	public static function acceptances( int $user_id ): array {
		return array_values( array_filter( get_user_meta( $user_id, 'ita_rules_acceptance', false ), 'is_array' ) );
	}

	/** L'azienda deve accettare di nuovo: la versione in vigore lo richiede e non ha ancora accettato entrambe le spunte. */
	public static function needs_acceptance( int $user_id ): bool {
		$current = self::current_id();
		if ( ! $current || '1' !== get_post_meta( $current, 'ita_reaccept', true ) ) {
			return false;
		}
		$done = array();
		foreach ( self::acceptances( $user_id ) as $a ) {
			if ( (int) ( $a['version_id'] ?? 0 ) === $current ) {
				$done[ (string) ( $a['type'] ?? '' ) ] = true;
			}
		}
		return ! ( isset( $done['rules'] ) && isset( $done['clauses'] ) );
	}

	// ---- Testi delle spunte (uguali in registrazione e nella nuova accettazione) ----

	/** Link "Regolamento ITA – International Taste Awards®" alla pagina in vigore, in una nuova scheda. */
	public static function link(): string {
		$text = __( 'Regolamento ITA – International Taste Awards®', 'ita-entries' );
		$url  = Data::page_url( array( 'regolamento' ) );
		return '' === $url ? esc_html( $text ) : '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
	}

	public static function rules_text(): string {
		/* translators: %s: link al regolamento */
		return sprintf( __( 'Dichiaro di aver letto e di accettare integralmente il %s relativo all\'edizione in corso.', 'ita-entries' ), self::link() );
	}

	/** Testo definitivo di Simone (messaggio del 14 nov 2026), coerente con l'art. 32 del Regolamento v1.0. */
	public static function clauses_text(): string {
		/* translators: %s: link al regolamento */
		return sprintf( __( 'Ai sensi e per gli effetti degli artt. 1341 e 1342 del Codice Civile, dichiaro di approvare specificamente le clausole del %s relativo all\'edizione in corso concernenti: dichiarazioni e decadenze; perdita della gratuità; sconti, ricalcoli e assenza di rimborso; spedizioni, dogana e rischi di trasporto; termini e decadenze; limitazioni di responsabilità; embargo e revoca dei riconoscimenti; pubblicazione e riservatezza dei risultati; utilizzo e revoca dei badge; utilizzo del marchio ITA; forza maggiore e modifiche organizzative; mancati rimborsi; legge applicabile e Foro esclusivo di Brescia.', 'ita-entries' ), self::link() );
	}

	// ---- Nuova accettazione nell'area riservata ----

	/** Riquadro con le due spunte, se serve. Vuoto altrimenti. */
	public static function reaccept_box(): string {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! self::needs_acceptance( $user_id ) ) {
			return '';
		}
		$error = 'rules_required' === ( $_GET['ita_notice'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$html  = '<div class="ita-notice ita-rules-box"><p><strong>' . esc_html__( 'È in vigore una nuova versione del regolamento.', 'ita-entries' ) . '</strong> ';
		/* translators: %s: versione del regolamento */
		$html .= esc_html( sprintf( __( 'Per continuare a confermare prodotti accetta il regolamento aggiornato (%s).', 'ita-entries' ), self::label( self::current_id() ) ) ) . '</p>';
		if ( $error ) {
			$html .= '<p class="ita-error" role="alert">' . esc_html__( 'Servono entrambe le spunte.', 'ita-entries' ) . '</p>';
		}
		$html .= '<form method="post" class="ita-form"><input type="hidden" name="ita_action" value="reaccept_rules">' . wp_nonce_field( 'ita_reaccept_rules', 'ita_nonce', true, false );
		$html .= Form::checkbox( 'consent_rules', self::rules_text(), array(), array(), false, true );
		$html .= Form::checkbox( 'consent_clauses', self::clauses_text(), array(), array(), false, true );
		$html .= Form::button( __( 'Accetto', 'ita-entries' ) ) . '</form></div>';
		return $html;
	}

	public static function handle_reaccept(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'reaccept_rules' !== ( $_POST['ita_action'] ?? '' ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$nonce = isset( $_POST['ita_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_reaccept_rules' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$back = remove_query_arg( 'ita_notice', wp_get_referer() ? wp_get_referer() : Data::account_url() );
		if ( empty( $_POST['consent_rules'] ) || empty( $_POST['consent_clauses'] ) ) {
			wp_safe_redirect( add_query_arg( 'ita_notice', 'rules_required', $back ) );
			exit;
		}
		$user_id = get_current_user_id();
		self::record( $user_id, 'rules', 'reaccept' );
		self::record( $user_id, 'clauses', 'reaccept' );
		wp_safe_redirect( add_query_arg( 'ita_notice', 'rules_accepted', $back ) );
		exit;
	}

	// ---- Pannello ----

	/** Sezione "Regolamento" nelle Impostazioni: versione in vigore, pubblicazione, storico. */
	public static function settings_section(): void {
		$current = self::current_id();
		$state   = isset( $_GET['ita_rules'] ) ? sanitize_key( wp_unslash( $_GET['ita_rules'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<hr><h2 id="ita-rules">' . esc_html__( 'Regolamento', 'ita-entries' ) . '</h2>';
		if ( 'published' === $state ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Nuova versione del regolamento pubblicata.', 'ita-entries' ) . '</p></div>';
		} elseif ( 'error' === $state ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Versione non pubblicata: servono numero e data validi e una pagina con indirizzo "regolamento".', 'ita-entries' ) . '</p></div>';
		}
		/* translators: %s: versione */
		echo '<p>' . esc_html( $current ? sprintf( __( 'In vigore: %s.', 'ita-entries' ), self::label( $current ) ) : __( 'Nessuna versione pubblicata: le accettazioni vengono registrate senza versione.', 'ita-entries' ) ) . '</p>';
		echo '<p>' . esc_html__( 'Prima modifica e aggiorna la pagina "Regolamento" (e la sua traduzione), poi pubblica qui la nuova versione: il sistema ne salva una copia fissa, che non si può più cambiare, e da quel momento ogni accettazione fa riferimento a questa versione.', 'ita-entries' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ita_publish_rules">';
		wp_nonce_field( 'ita_publish_rules', 'ita_rules_nonce' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ita-rules-version">' . esc_html__( 'Numero di versione', 'ita-entries' ) . '</label></th><td><input type="text" name="rules_version" id="ita-rules-version" class="small-text" style="width:6em" placeholder="1.0"></td></tr>';
		echo '<tr><th scope="row"><label for="ita-rules-date">' . esc_html__( 'Data della versione', 'ita-entries' ) . '</label></th><td><input type="date" name="rules_date" id="ita-rules-date" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Nuova accettazione', 'ita-entries' ) . '</th><td><label><input type="checkbox" name="rules_reaccept" value="1"> ' . esc_html__( 'Chiedi alle aziende già registrate di accettare questa versione (modifiche sostanziali). Finché non accettano non possono confermare prodotti.', 'ita-entries' ) . '</label></td></tr>';
		echo '</table>';
		submit_button( __( 'Pubblica nuova versione', 'ita-entries' ), 'secondary' );
		echo '</form>';

		$versions = self::versions();
		if ( $versions ) {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Versione', 'ita-entries' ) . '</th><th>' . esc_html__( 'Lingue', 'ita-entries' ) . '</th><th>' . esc_html__( 'Impronta (SHA-256, italiano)', 'ita-entries' ) . '</th><th>' . esc_html__( 'Nuova accettazione', 'ita-entries' ) . '</th><th>' . esc_html__( 'Pubblicata il', 'ita-entries' ) . '</th></tr></thead><tbody>';
			foreach ( $versions as $v ) {
				$langs = array_filter( array( 'it', 'en' ), static fn( string $l ): bool => '' !== (string) get_post_meta( $v->ID, 'ita_hash_' . $l, true ) );
				echo '<tr><td>' . esc_html( self::label( $v->ID ) . ( $v->ID === $current ? ' (' . __( 'in vigore', 'ita-entries' ) . ')' : '' ) ) . '</td><td>' . esc_html( strtoupper( implode( ', ', $langs ) ) ) . '</td><td><code>' . esc_html( substr( (string) get_post_meta( $v->ID, 'ita_hash_it', true ), 0, 16 ) ) . '…</code></td><td>' . esc_html( '1' === get_post_meta( $v->ID, 'ita_reaccept', true ) ? __( 'Sì', 'ita-entries' ) : __( 'No', 'ita-entries' ) ) . '</td><td>' . esc_html( get_the_date( 'd/m/Y H:i', $v ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/** Storico delle accettazioni nel profilo dell'azienda (pannello). */
	public static function profile_history( int $user_id ): void {
		$list = self::acceptances( $user_id );
		echo '<h3>' . esc_html__( 'Accettazioni del regolamento', 'ita-entries' ) . '</h3>';
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'Nessuna accettazione registrata con versione (account creato prima della gestione delle versioni).', 'ita-entries' ) . '</p>';
			return;
		}
		$types = array(
			'rules'   => __( 'Regolamento', 'ita-entries' ),
			'clauses' => __( 'Clausole artt. 1341-1342 c.c.', 'ita-entries' ),
		);
		$contexts = array(
			'registration' => __( 'registrazione', 'ita-entries' ),
			'reaccept'     => __( 'nuova accettazione', 'ita-entries' ),
			'confirmation' => __( 'conferma prodotti', 'ita-entries' ),
		);
		echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Data e ora', 'ita-entries' ) . '</th><th>' . esc_html__( 'Cosa', 'ita-entries' ) . '</th><th>' . esc_html__( 'Dove', 'ita-entries' ) . '</th><th>' . esc_html__( 'Versione', 'ita-entries' ) . '</th><th>' . esc_html__( 'Lingua', 'ita-entries' ) . '</th><th>IP</th></tr></thead><tbody>';
		foreach ( array_reverse( $list ) as $a ) {
			$version = (string) ( $a['version'] ?? '' );
			$vdate   = (string) ( $a['version_date'] ?? '' );
			echo '<tr><td>' . esc_html( (string) ( $a['local'] ?? $a['at'] ?? '' ) ) . '</td><td>' . esc_html( $types[ $a['type'] ?? '' ] ?? (string) ( $a['type'] ?? '' ) ) . '</td><td>' . esc_html( $contexts[ $a['context'] ?? '' ] ?? '' ) . '</td><td>' . esc_html( '' !== $version ? $version . ' – ' . $vdate : '–' ) . '</td><td>' . esc_html( strtoupper( (string) ( $a['lang'] ?? '' ) ) ) . '</td><td>' . esc_html( (string) ( $a['ip'] ?? '' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
