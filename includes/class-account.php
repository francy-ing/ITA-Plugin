<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Area riservata = pagina "Il mio account" di WooCommerce, con due schede in più: Prodotti e Dati azienda.
 * Accesso, recupero password, ordini e dettagli dell'account restano quelli di WooCommerce.
 * Gli indirizzi delle schede sono in italiano; con WPML si traducono in String Translation (endpoint WooCommerce).
 */
final class Account {

	public const PRODUCTS = 'prodotti';
	public const COMPANY  = 'dati-azienda';

	/** Si aumenta quando cambiano le schede, per rigenerare gli indirizzi una volta sola. */
	private const REWRITE_VERSION = '1';

	public static function init(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::PRODUCTS . '_title', array( self::class, 'products_title' ) );
		add_filter( 'woocommerce_endpoint_' . self::COMPANY . '_title', array( self::class, 'company_title' ) );
		add_action( 'woocommerce_account_' . self::PRODUCTS . '_endpoint', array( self::class, 'render_products' ) );
		add_action( 'woocommerce_account_' . self::COMPANY . '_endpoint', array( self::class, 'render_company' ) );
		add_action( 'woocommerce_account_dashboard', array( self::class, 'dashboard' ) );
		add_action( 'init', array( self::class, 'maybe_flush' ), 99 );
		add_action( 'woocommerce_account_content', array( self::class, 'query_notice' ), 5 );
		add_action( 'woocommerce_before_customer_login_form', array( self::class, 'query_notice' ) );
		add_filter( 'gettext_Avada', array( self::class, 'avada_text' ), 10, 2 );
		add_filter( 'gettext_woocommerce', array( self::class, 'woocommerce_text' ), 10, 2 );
		add_filter( 'woocommerce_gateway_title', array( self::class, 'gateway_title' ), 10, 2 );
	}

	/** Messaggi passati nell'indirizzo (?ita_notice=…): registrazione, verifica email, reinvio. */
	public static function query_notice(): void {
		$code = isset( $_GET['ita_notice'] ) ? sanitize_key( wp_unslash( $_GET['ita_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $code, array( 'registered', 'verified', 'verify_already', 'verify_invalid', 'verify_resent', 'rules_accepted' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ita-forms' );
		$class = 'verify_invalid' === $code ? 'ita-error' : 'ita-notice';
		echo '<p class="' . esc_attr( $class ) . '" role="status">' . esc_html( Messages::notice( $code ) ) . '</p>';
	}

	/** Titolo "Dashboard" dell'area riservata: Avada non ha la traduzione italiana. */
	public static function avada_text( string $translation, string $text ): string {
		if ( 'Dashboard' === $text && ! is_admin() ) {
			return __( 'Bacheca', 'ita-entries' );
		}
		return $translation;
	}

	/**
	 * Testo della bacheca di WooCommerce: parla di indirizzi di spedizione, che qui non esistono.
	 * Segnaposto originali: %1$s ordini, %2$s indirizzi (non usato), %3$s dati dell'account.
	 */
	public static function woocommerce_text( string $translation, string $text ): string {
		if ( 0 === strpos( $text, 'From your account dashboard you can view your' ) ) {
			return __( 'Da qui puoi gestire i tuoi prodotti, vedere <a href="%1$s">ordini e pagamenti</a> e modificare <a href="%3$s">password e dati di accesso</a>.', 'ita-entries' );
		}
		return $translation;
	}

	/** Il plugin Stripe chiama la carta "Metodi di pagamento": per le aziende è più chiaro così. */
	public static function gateway_title( string $title, string $gateway_id = '' ): string {
		if ( 'stripe' === $gateway_id && ! is_admin() ) {
			return __( 'Carta di credito o debito', 'ita-entries' );
		}
		return $title;
	}

	public static function query_vars( array $vars ): array {
		$vars[ self::PRODUCTS ] = self::PRODUCTS;
		$vars[ self::COMPANY ]  = self::COMPANY;
		return $vars;
	}

	/** WooCommerce registra gli indirizzi delle schede su init: dopo un cambio vanno rigenerati. */
	public static function maybe_flush(): void {
		if ( get_option( 'ita_entries_rewrite' ) !== self::REWRITE_VERSION && function_exists( 'WC' ) ) {
			flush_rewrite_rules( false );
			update_option( 'ita_entries_rewrite', self::REWRITE_VERSION );
		}
	}

	/** Bacheca, Prodotti, Ordini, Dati azienda, Dettagli account, Esci. Download e indirizzi non servono. */
	public static function menu( array $items ): array {
		$out = array();
		foreach ( $items as $key => $label ) {
			if ( in_array( $key, array( 'downloads', 'edit-address' ), true ) ) {
				continue;
			}
			if ( 'customer-logout' === $key ) {
				$out[ self::COMPANY ] = self::company_title();
			}
			$out[ $key ] = $label;
			if ( 'dashboard' === $key ) {
				$out[ self::PRODUCTS ] = self::products_title();
			}
		}
		return $out;
	}

	public static function products_title(): string {
		return __( 'Prodotti', 'ita-entries' );
	}

	public static function company_title(): string {
		return __( 'Dati azienda', 'ita-entries' );
	}

	public static function render_products(): void {
		echo Entries::render(); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML già escapato
	}

	public static function render_company(): void {
		wp_enqueue_style( 'ita-forms' );
		$user_id = get_current_user_id();
		if ( ! Data::is_company() ) {
			echo '<p>' . esc_html__( 'Questa scheda è riservata alle aziende partecipanti.', 'ita-entries' ) . '</p>';
			return;
		}
		$m    = static fn( string $key ): string => (string) get_user_meta( $user_id, 'ita_' . $key, true );
		$same = '0' !== $m( 'billing_same' );
		$rows = array();
		foreach ( Data::COMPANY_META as $key ) {
			if ( 'billing_same' === $key || ( $same && 0 === strpos( $key, 'billing_' ) ) ) {
				continue;
			}
			$value = $m( $key );
			if ( 'revenue_bracket' === $key ) {
				$value = Messages::bracket_label( $value );
			} elseif ( 'language' === $key ) {
				$value = Messages::language_label( $value );
			} elseif ( 'country' === $key ) {
				$value = Data::countries()[ $value ] ?? $value;
			}
			if ( '' !== $value ) {
				$rows[ Messages::field_label( $key ) ] = $value;
			}
		}
		$social = 'social_approved' === $m( 'account_status' );
		$rows[ __( 'Tipo di account', 'ita-entries' ) ]  = $social ? __( 'Social Approved (gratuito)', 'ita-entries' ) : __( 'Ordinario', 'ita-entries' );
		$rows[ __( 'Totale già versato', 'ita-entries' ) ] = Messages::money( (int) $m( 'paid_cents' ) ) . ' ' . __( '(IVA esclusa)', 'ita-entries' );

		echo '<table class="ita-table"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ita-hint">' . esc_html__( 'Per modificare questi dati scrivi a ITA: la Partita IVA e la fascia di fatturato determinano tariffe e fatture.', 'ita-entries' ) . '</p>';
	}

	/** In cima alla bacheca: quanti prodotti in bozza e confermati, ed eventuale pagamento in sospeso. */
	public static function dashboard(): void {
		if ( ! Data::is_company() ) {
			return;
		}
		wp_enqueue_style( 'ita-forms' );
		$counts = Entries::counts( get_current_user_id() );
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: bozze, 2: prodotti confermati */
				__( 'Prodotti in bozza: %1$d. Prodotti confermati: %2$d.', 'ita-entries' ),
				$counts['draft'],
				$counts['confirmed']
			)
		) . '</p>';
		if ( 'registered' !== ( $_GET['ita_notice'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- appena registrata ha già il messaggio
			echo Mailer::unverified_notice(); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML già escapato
		}
		echo Rules::reaccept_box(); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML già escapato
		echo Entries::open_order_notice(); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML già escapato
		echo '<p><a class="fusion-button button-default button-flat button-medium" href="' . esc_url( Data::products_url() ) . '">' . esc_html__( 'Vai ai tuoi prodotti', 'ita-entries' ) . '</a></p>';
	}
}
