<?php
declare(strict_types=1);

namespace ITA_Entries;

/** Ruolo dei partecipanti, tipo di contenuto "prodotto", categorie e schede nel pannello. */
final class Data {

	public const ROLE = 'ita_company';
	public const CPT  = 'ita_entry';
	public const TAX  = 'ita_category';
	public const CAP  = 'ita_manage';

	/**
	 * Stati in cui l'azienda può modificare la scheda. Documento di progettazione (5.5): solo la bozza.
	 * Da confermare con Simone; per cambiarlo basta questa riga (o il filtro ita_entries_editable_statuses).
	 */
	/** L'azienda modifica la scheda fino al pagamento (risposta di Simone, 26 nov 2026); dopo, le modifiche le fa ITA dal pannello. */
	public const EDITABLE_STATUSES = array( 'draft', 'awaiting_payment' );

	public const COMPANY_META = array(
		'company_name', 'vat', 'country', 'address', 'city', 'state', 'zip', 'revenue_bracket', 'billing_same',
		'billing_address', 'billing_city', 'billing_state', 'billing_zip', 'pec', 'sdi_code', 'referent_name',
		'referent_phone', 'language',
	);

	private const ADDRESS_FIELDS = array(
		'city'     => 'city',
		'state'    => 'state',
		'postcode' => 'postcode',
	);

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_action( self::TAX . '_add_form_fields', array( self::class, 'term_add_field' ) );
		add_action( self::TAX . '_edit_form_fields', array( self::class, 'term_edit_field' ) );
		add_action( 'created_' . self::TAX, array( self::class, 'term_save' ) );
		add_action( 'edited_' . self::TAX, array( self::class, 'term_save' ) );
		add_action( 'show_user_profile', array( self::class, 'profile_section' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile_section' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'profile_save' ) );
		add_action( 'admin_notices', array( self::class, 'profile_error' ) );
		add_action( 'admin_init', array( self::class, 'keep_companies_out_of_admin' ) );
		add_action( 'admin_init', array( self::class, 'backfill_codes' ) );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ) );
	}

	public static function activate(): void {
		self::register();
		add_role( self::ROLE, __( 'Partecipante ITA', 'ita-entries' ), array( 'read' => true ) );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP );
		}
		self::seed_categories();
		flush_rewrite_rules();
	}

	public static function register(): void {
		$cap = self::CAP;
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Iscrizioni', 'ita-entries' ),
					'singular_name' => __( 'Prodotto', 'ita-entries' ),
					'menu_name'     => __( 'ITA Iscrizioni', 'ita-entries' ),
					'all_items'     => __( 'Tutti i prodotti', 'ita-entries' ),
					'edit_item'     => __( 'Prodotto iscritto', 'ita-entries' ),
					'search_items'  => __( 'Cerca prodotti', 'ita-entries' ),
					'not_found'     => __( 'Nessun prodotto iscritto.', 'ita-entries' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-awards',
				'supports'        => array( 'title' ),
				'has_archive'     => false,
				'rewrite'         => false,
				'query_var'       => false,
				'capability_type' => array( 'ita_entry', 'ita_entries' ),
				'map_meta_cap'    => true,
				'capabilities'    => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'create_posts'           => 'do_not_allow', // i prodotti li crea solo l'azienda dall'area riservata
				),
			)
		);

		register_taxonomy(
			self::TAX,
			array( self::CPT ),
			array(
				'labels'            => array(
					'name'          => __( 'Categorie ITA', 'ita-entries' ),
					'singular_name' => __( 'Categoria', 'ita-entries' ),
					'menu_name'     => __( 'Categorie', 'ita-entries' ),
					'add_new_item'  => __( 'Aggiungi categoria o sottocategoria', 'ita-entries' ),
					'edit_item'     => __( 'Modifica categoria', 'ita-entries' ),
					'parent_item'   => __( 'Categoria superiore', 'ita-entries' ),
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => false,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => $cap,
					'edit_terms'   => $cap,
					'delete_terms' => $cap,
					'assign_terms' => $cap,
				),
			)
		);

		register_term_meta(
			self::TAX,
			'ita_constraint',
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => false,
				'sanitize_callback' => array( self::class, 'sanitize_constraint' ),
			)
		);
		register_term_meta(
			self::TAX,
			'ita_restricted',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'show_in_rest'      => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);
	}

	/** Categorie provvisorie, solo se non ne esiste ancora nessuna: si modificano dal pannello. */
	private static function seed_categories(): void {
		$existing = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) );
		if ( is_wp_error( $existing ) || $existing ) {
			return;
		}
		$seed = array(
			'Birra'               => array( false, array( 'Lager chiara', 'IPA', 'Stout' ) ),
			'Olio extravergine'   => array( false, array( 'Fruttato leggero', 'Fruttato intenso' ) ),
			'Cioccolato'          => array( false, array( 'Fondente', 'Al latte' ) ),
			'Salumi'              => array( true, array( 'Prosciutto crudo', 'Salame' ) ),
			'Formaggi'            => array( true, array( 'Pasta dura', 'Erborinati' ) ),
		);
		foreach ( $seed as $name => $data ) {
			$parent = wp_insert_term( $name, self::TAX );
			if ( is_wp_error( $parent ) ) {
				continue;
			}
			foreach ( $data[1] as $sub ) {
				$child = wp_insert_term( $sub, self::TAX, array( 'parent' => (int) $parent['term_id'] ) );
				if ( ! is_wp_error( $child ) && $data[0] ) {
					update_term_meta( (int) $child['term_id'], 'ita_constraint', 'animal' );
				}
			}
		}
	}

	public static function editable( int $entry_id ): bool {
		$statuses = (array) apply_filters( 'ita_entries_editable_statuses', self::EDITABLE_STATUSES );
		return in_array( self::status( $entry_id ), $statuses, true );
	}

	/** Tutti gli stati del prodotto, in ordine di percorso (documento di progettazione, capitolo 5.5). */
	public const STATUSES = array(
		'draft', 'awaiting_payment', 'confirmed', 'window_assigned', 'sample_arrived', 'sample_received', 'sample_invalid',
		'free_expired', 'excluded', 'in_evaluation', 'evaluated', 'notified', 'published',
	);

	/** Stati che il gestore può impostare a mano. Bozza, attesa di pagamento e pubblicazione restano al sistema. */
	public const MANAGER_STATUSES = array(
		'confirmed', 'window_assigned', 'sample_arrived', 'sample_received', 'sample_invalid', 'free_expired', 'excluded',
		'in_evaluation', 'evaluated', 'notified',
	);

	/**
	 * Cambia lo stato e lo registra (data, da quale stato, chi, perché), così ogni passaggio resta verificabile.
	 */
	public static function set_status( int $entry_id, string $status, string $note = '' ): void {
		$old = get_post_meta( $entry_id, 'ita_status', true );
		$old = is_string( $old ) ? $old : '';
		if ( $old === $status ) {
			return;
		}
		update_post_meta( $entry_id, 'ita_status', $status );
		if ( 'confirmed' === $status ) {
			self::ensure_code( $entry_id );
		}
		add_post_meta(
			$entry_id,
			'ita_status_log',
			array(
				'at'   => gmdate( 'c' ),
				'from' => $old,
				'to'   => $status,
				'by'   => get_current_user_id(),
				'note' => $note,
			)
		);
	}

	public static function status( int $entry_id ): string {
		$status = get_post_meta( $entry_id, 'ita_status', true );
		return is_string( $status ) && '' !== $status ? $status : 'draft';
	}

	public static function edition_year(): int {
		$year = (int) get_option( 'ita_entries_edition_year', 2028 );
		return (int) apply_filters( 'ita_entries_edition_year', $year > 2000 ? $year : 2028 );
	}

	public static function pricing_config(): array {
		$stored = get_option( 'ita_entries_pricing' );
		return is_array( $stored ) ? $stored : Pricing::default_config();
	}

	/** @return array<string,string> codice ISO => nome */
	/**
	 * Paesi per produzione e spedizione del prodotto: quelli di WooCommerce più l'Irlanda del Nord,
	 * che per le merci segue regole proprie (non è nella lista dei Paesi della sede dell'azienda).
	 *
	 * @return array<string,string>
	 */
	public static function product_countries(): array {
		$out = array();
		foreach ( self::countries() as $code => $name ) {
			$out[ $code ] = $name;
			if ( 'GB' === $code ) {
				$out[ Countries::NORTHERN_IRELAND ] = __( 'Regno Unito – Irlanda del Nord', 'ita-entries' );
			}
		}
		if ( ! isset( $out[ Countries::NORTHERN_IRELAND ] ) ) {
			$out[ Countries::NORTHERN_IRELAND ] = __( 'Regno Unito – Irlanda del Nord', 'ita-entries' );
		}
		return $out;
	}

	public static function countries(): array {
		if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
			$list = WC()->countries->get_countries();
			if ( is_array( $list ) && $list ) {
				return $list;
			}
		}
		$fallback = array();
		foreach ( array_merge( Countries::eu(), Countries::direct_animal(), Countries::blocked() ) as $code ) {
			$fallback[ $code ] = $code;
		}
		return $fallback;
	}

	/**
	 * Indirizzo della prima pagina pubblicata con uno degli slug indicati, vuoto se non esiste.
	 * Gli slug sono quelli della pagina italiana; con WPML si restituisce la versione nella lingua
	 * di chi naviga, oppure quella italiana se la traduzione non esiste ancora.
	 */
	public static function page_url( array $slugs ): string {
		foreach ( $slugs as $slug ) {
			$page = get_page_by_path( $slug );
			if ( ! $page instanceof \WP_Post ) {
				$page = self::default_language_page( $slug );
			}
			if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
				$page_id = (int) apply_filters( 'wpml_object_id', $page->ID, 'page', true );
				$url     = get_permalink( $page_id ? $page_id : $page->ID );
				return is_string( $url ) ? $url : '';
			}
		}
		return '';
	}

	/**
	 * Area riservata: è la pagina "Il mio account" di WooCommerce (rinominata "Area riservata").
	 * Si trova tramite WooCommerce, che con WPML restituisce già la versione nella lingua giusta.
	 */
	public static function account_url(): string {
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$url = wc_get_page_permalink( 'myaccount' );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return self::page_url( array( 'area-riservata' ) );
	}

	/** Scheda "Prodotti" dell'area riservata. */
	public static function products_url(): string {
		if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
			return wc_get_account_endpoint_url( Account::PRODUCTS );
		}
		return self::account_url();
	}

	/** Date dell'edizione, modificabili da ITA Iscrizioni → Impostazioni (giorno; vale fino alle 23:59). */
	public const DATE_DEFAULTS = array(
		'windows_start'         => '2027-01-07',
		'cold_block_start'      => '2027-06-01',
		'cold_block_end'        => '2027-08-31',
		'freezer_block_start'   => '2027-04-01',
		'freezer_block_end'     => '2027-10-31',
		'free_deadline'         => '2027-08-31',
		'free_sample_deadline'  => '2027-09-30',
		'final_sample_deadline' => '2027-11-26',
	);

	/** Testi di spedizione: segnaposto finché Simone non dà indirizzo e istruzioni definitivi. */
	public const SHIPPING_DEFAULTS = array(
		'address'      => "International Taste Academy sas\n[Indirizzo di consegna dei campioni da definire]\nItalia",
		'instructions' => "Invia almeno due confezioni commerciali separate del prodotto, in quantità sufficiente alla valutazione, integre e non scadute. Usa un corriere o un vettore professionale (non sono ammesse consegne a mano); per i prodotti refrigerati o congelati serve un trasporto a temperatura controllata. Scrivi il codice di iscrizione in modo ben visibile su ogni pacco e metti nel pacco il foglio di spedizione stampato. [Giorni e orari di consegna: da definire con ITA.]",
	);

	public static function shipping_setting( string $key ): string {
		$stored = get_option( 'ita_entries_shipping' );
		return is_array( $stored ) && isset( $stored[ $key ] ) && '' !== trim( (string) $stored[ $key ] ) ? (string) $stored[ $key ] : ( self::SHIPPING_DEFAULTS[ $key ] ?? '' );
	}

	// ---- Finestre di spedizione ----

	/** @return list<string> lunedì delle settimane dall'apertura alla chiusura */
	public static function windows(): array {
		return Windows::weeks( self::date_setting( 'windows_start' ), self::date_setting( 'final_sample_deadline' ) );
	}

	public static function window_status( string $monday ): string {
		$all = get_option( 'ita_entries_windows' );
		$st  = is_array( $all ) && isset( $all[ $monday ] ) ? (string) $all[ $monday ] : Windows::OPEN;
		return in_array( $st, Windows::STATUSES, true ) ? $st : Windows::OPEN;
	}

	/** Settimana aperta e adatta alla conservazione del prodotto. */
	public static function window_usable( string $monday, string $refrigeration ): bool {
		return in_array( $monday, self::windows(), true )
			&& Windows::OPEN === self::window_status( $monday )
			&& Windows::compatible( $monday, $refrigeration, self::cold_blocks() );
	}

	/**
	 * Periodi senza spedizioni per refrigerati e congelati (regolamento artt. 16-17).
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function cold_blocks(): array {
		return array(
			'fridge'  => array( self::date_setting( 'cold_block_start' ), self::date_setting( 'cold_block_end' ) ),
			'freezer' => array( self::date_setting( 'freezer_block_start' ), self::date_setting( 'freezer_block_end' ) ),
		);
	}

	/** Data in parole ("31 agosto 2027"): WordPress in italiano scrive i mesi con la maiuscola, qui minuscoli. */
	public static function date_words( int $timestamp, string $format = 'j F Y' ): string {
		$text = wp_date( $format, $timestamp );
		return 0 === strpos( determine_locale(), 'it' ) ? mb_strtolower( $text ) : $text;
	}

	/** "7–8 gennaio 2027" oppure "29 marzo – 2 aprile 2027". */
	public static function window_label( string $monday ): string {
		if ( '' === $monday ) {
			return '';
		}
		list( $a, $b ) = Windows::span( $monday, self::date_setting( 'windows_start' ), self::date_setting( 'final_sample_deadline' ) );
		$ta = strtotime( $a . ' 12:00:00' );
		$tb = strtotime( $b . ' 12:00:00' );
		if ( $a === $b ) {
			return self::date_words( $ta );
		}
		if ( gmdate( 'm', $ta ) === gmdate( 'm', $tb ) ) {
			return wp_date( 'j', $ta ) . '–' . self::date_words( $tb );
		}
		return self::date_words( $ta, 'j F' ) . ' – ' . self::date_words( $tb );
	}

	// ---- Codice di iscrizione ----

	/** Assegna il codice (ITA28-0001) al primo passaggio a "confermato"; non cambia mai più. */
	public static function ensure_code( int $entry_id ): string {
		$code = (string) get_post_meta( $entry_id, 'ita_code', true );
		if ( '' !== $code ) {
			return $code;
		}
		$year    = (int) get_post_meta( $entry_id, 'ita_edition_year', true );
		$year    = $year > 2000 ? $year : self::edition_year();
		$counter = 'ita_entries_code_counter_' . $year;
		$next    = (int) get_option( $counter, 0 ) + 1;
		update_option( $counter, $next, false );
		$code = Windows::entry_code( $year, $next );
		update_post_meta( $entry_id, 'ita_code', $code );
		return $code;
	}

	/** Una volta sola: codice ai prodotti già confermati prima che esistesse il codice, in ordine di inserimento. */
	public static function backfill_codes(): void {
		if ( get_option( 'ita_entries_codes_backfilled' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $ids as $id ) {
			if ( ! in_array( self::status( (int) $id ), array( 'draft', 'awaiting_payment' ), true ) ) {
				self::ensure_code( (int) $id );
			}
		}
		update_option( 'ita_entries_codes_backfilled', 1, false );
	}

	public static function date_setting( string $key ): string {
		$stored = get_option( 'ita_entries_dates' );
		$value  = is_array( $stored ) && ! empty( $stored[ $key ] ) ? (string) $stored[ $key ] : ( self::DATE_DEFAULTS[ $key ] ?? '' );
		return (string) apply_filters( 'ita_entries_' . $key, $value );
	}

	private static function end_of_day( string $key ): \DateTimeImmutable {
		$value = self::date_setting( $key );
		$value = 10 === strlen( $value ) ? $value . ' 23:59:59' : $value;
		return new \DateTimeImmutable( $value, wp_timezone() );
	}

	/** Ultimo momento utile per ottenere il prodotto gratuito (conferma entro questa data). */
	public static function free_deadline(): \DateTimeImmutable {
		return self::end_of_day( 'free_deadline' );
	}

	/** Ultimo giorno per l'arrivo del campione del prodotto gratuito. */
	public static function free_sample_deadline(): \DateTimeImmutable {
		return self::end_of_day( 'free_sample_deadline' );
	}

	/** Termine ultimo di arrivo dei campioni e chiusura del modulo, capitolo 5.9. */
	public static function final_sample_deadline(): \DateTimeImmutable {
		return self::end_of_day( 'final_sample_deadline' );
	}

	public static function free_open(): bool {
		return new \DateTimeImmutable( 'now', wp_timezone() ) <= self::free_deadline();
	}

	/** Con WPML attivo e lingua corrente diversa dall'italiano, get_page_by_path non vede la pagina italiana. */
	private static function default_language_page( string $slug ): ?\WP_Post {
		$default = apply_filters( 'wpml_default_language', null );
		if ( ! is_string( $default ) || '' === $default ) {
			return null;
		}
		$current = apply_filters( 'wpml_current_language', null );
		do_action( 'wpml_switch_language', $default );
		$page = get_page_by_path( $slug );
		do_action( 'wpml_switch_language', $current );
		return $page instanceof \WP_Post ? $page : null;
	}

	// ---- Categorie e lingue (WPML) ----
	// Sul prodotto si salva sempre l'id della sottocategoria nella lingua principale (italiano), così
	// gestore, giuria ed esportazioni vedono un solo elenco. Nel modulo si mostra la versione nella
	// lingua di chi naviga. Senza WPML i filtri restituiscono l'id così com'è.

	/** Id della categoria nella lingua principale del sito. */
	public static function term_canonical( int $term_id ): int {
		if ( $term_id <= 0 ) {
			return $term_id;
		}
		$default = apply_filters( 'wpml_default_language', null );
		$id      = apply_filters( 'wpml_object_id', $term_id, self::TAX, true, $default );
		return $id ? (int) $id : $term_id;
	}

	/** Id della categoria nella lingua di chi naviga (o l'originale se non è tradotta). */
	public static function term_localized( int $term_id ): int {
		if ( $term_id <= 0 ) {
			return $term_id;
		}
		$id = apply_filters( 'wpml_object_id', $term_id, self::TAX, true );
		return $id ? (int) $id : $term_id;
	}

	public static function sanitize_constraint( $value ): string {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, array( 'animal', 'plant', 'check_animal', 'check_plant' ), true ) ? $value : ''; // come Validator::CONSTRAINTS
	}

	/** Vincolo salvato su un singolo termine; "ita_restricted" delle versioni fino alla 0.11 vale "animale". */
	private static function own_constraint( int $term_id ): string {
		$value = self::sanitize_constraint( get_term_meta( $term_id, 'ita_constraint', true ) );
		if ( '' === $value && (bool) get_term_meta( $term_id, 'ita_restricted', true ) ) {
			$value = 'animal';
		}
		return $value;
	}

	/**
	 * Vincolo di provenienza della sottocategoria (il suo, altrimenti quello della categoria), letto sempre
	 * dalla categoria originale italiana, così una traduzione non può perderlo. Vuoto = nessun vincolo.
	 */
	public static function term_constraint( \WP_Term $term ): string {
		$own = self::own_constraint( self::term_canonical( (int) $term->term_id ) );
		if ( '' !== $own || ! $term->parent ) {
			return $own;
		}
		return self::own_constraint( self::term_canonical( (int) $term->parent ) );
	}

	public static function term_restricted( \WP_Term $term ): bool {
		return '' !== self::term_constraint( $term );
	}

	/** @return array<string,string> */
	public static function constraint_labels(): array {
		return array(
			''             => __( 'Nessun vincolo', 'ita-entries' ),
			'animal'       => __( 'Origine animale (controlli veterinari)', 'ita-entries' ),
			'plant'        => __( 'Vegetali (controlli fitosanitari)', 'ita-entries' ),
			'check_animal' => __( 'Da verificare: domanda su carne, pesce, latte o miele', 'ita-entries' ),
			'check_plant'  => __( 'Da verificare: domanda su frutta, verdura, semi o cereali freschi', 'ita-entries' ),
		);
	}

	/**
	 * Regole per la validazione dei prodotti: sottocategorie, vincoli, Paesi. Usate dall'area riservata e dal pannello.
	 *
	 * @return array<string,mixed>
	 */
	public static function entry_rules(): array {
		$terms = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) );
		$subs  = array();
		$cons  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $term->parent ) {
				continue;
			}
			$subs[] = (int) $term->term_id;
			$type   = self::term_constraint( $term );
			if ( '' !== $type ) {
				$cons[ (int) $term->term_id ] = $type;
			}
		}
		return array(
			'subcategories'          => $subs,
			'constraints'            => $cons,
			'valid_countries'        => array_keys( self::product_countries() ),
			'eu_countries'           => Countries::eu(),
			'direct_animal_countries' => Countries::direct_for( 'animal' ),
			'direct_plant_countries' => Countries::direct_for( 'plant' ),
			'blocked_countries'      => Countries::blocked(),
		);
	}

	/**
	 * "Categoria › Sottocategoria" nella lingua di chi guarda, a partire dall'id salvato sul prodotto.
	 * Unico punto in cui si compone il nome della categoria: elenco aziende, pannello, schede.
	 */
	public static function category_label( int $sub_id ): string {
		if ( $sub_id <= 0 ) {
			return '';
		}
		$sub = get_term( self::term_localized( $sub_id ), self::TAX );
		if ( ! $sub instanceof \WP_Term ) {
			return '';
		}
		$parent = $sub->parent ? get_term( (int) $sub->parent, self::TAX ) : null;
		return $parent instanceof \WP_Term ? $parent->name . ' › ' . $sub->name : $sub->name;
	}

	/**
	 * Categorie nell'ordine dell'elenco ufficiale (meta ita_order, impostata dall'importazione);
	 * quelle senza ordine vanno in fondo, in ordine alfabetico.
	 *
	 * @return list<\WP_Term>
	 */
	public static function sorted_terms(): array {
		$terms = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$key = static function ( \WP_Term $t ): int {
			$order = (int) get_term_meta( self::term_canonical( (int) $t->term_id ), 'ita_order', true );
			return $order > 0 ? $order : PHP_INT_MAX;
		};
		usort(
			$terms,
			static function ( \WP_Term $a, \WP_Term $b ) use ( $key ): int {
				return array( $key( $a ), $a->name ) <=> array( $key( $b ), $b->name );
			}
		);
		return $terms;
	}

	/**
	 * Importa un elenco di categorie (CategoryList): crea quelle che mancano, aggiorna ordine e vincoli,
	 * non cancella nulla. Le voci già presenti si riconoscono dal nome (maiuscole e apostrofi a parte).
	 *
	 * @return array{created:int,updated:int,extra:list<string>,errors:list<string>}
	 */
	public static function import_categories( string $text ): array {
		$parsed = CategoryList::parse( $text );
		$out    = array( 'created' => 0, 'updated' => 0, 'extra' => array(), 'errors' => $parsed['errors'] );
		if ( ! $parsed['categories'] ) {
			$out['errors'][] = __( 'Nessuna categoria trovata nel testo.', 'ita-entries' );
			return $out;
		}
		$seen = array();
		$find = static function ( string $name, int $parent ): ?\WP_Term {
			$terms = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'parent' => $parent ) );
			foreach ( is_array( $terms ) ? $terms : array() as $t ) {
				if ( CategoryList::same( $t->name, $name ) ) {
					return $t;
				}
			}
			return null;
		};
		$put = static function ( string $name, int $parent, int $order, string $constraint ) use ( $find, &$out, &$seen ): int {
			$term = $find( $name, $parent );
			if ( $term ) {
				$id = (int) $term->term_id;
				if ( $term->name !== $name ) {
					wp_update_term( $id, self::TAX, array( 'name' => $name ) );
				}
				++$out['updated'];
			} else {
				$new = wp_insert_term( $name, self::TAX, array( 'parent' => $parent ) );
				if ( is_wp_error( $new ) ) {
					$out['errors'][] = $name . ': ' . $new->get_error_message();
					return 0;
				}
				$id = (int) $new['term_id'];
				++$out['created'];
			}
			update_term_meta( $id, 'ita_order', $order );
			update_term_meta( $id, 'ita_constraint', $constraint );
			delete_term_meta( $id, 'ita_restricted' );
			$seen[ $id ] = true;
			return $id;
		};
		foreach ( $parsed['categories'] as $i => $cat ) {
			$pid = $put( $cat['name'], 0, ( $i + 1 ) * 1000, $cat['constraint'] );
			if ( ! $pid ) {
				continue;
			}
			foreach ( $cat['children'] as $j => $child ) {
				$put( $child['name'], $pid, ( $i + 1 ) * 1000 + $j + 1, $child['constraint'] );
			}
		}
		$all = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) );
		foreach ( is_array( $all ) ? $all : array() as $t ) {
			if ( ! isset( $seen[ (int) $t->term_id ] ) && self::term_canonical( (int) $t->term_id ) === (int) $t->term_id ) {
				$out['extra'][] = $t->name;
			}
		}
		return $out;
	}

	private static function wc_ready(): bool {
		return function_exists( 'WC' ) && WC() && isset( WC()->countries );
	}

	/** Impostazioni degli indirizzi per Paese, quelle di WooCommerce (etichette, obbligatorietà, province). */
	private static function wc_locale(): array {
		$locale            = WC()->countries->get_country_locale();
		$locale['default'] = WC()->countries->get_default_address_fields();
		return $locale;
	}

	/** @return array<string,mixed> */
	private static function locale_field( array $locale, string $country, string $field ): array {
		$base     = is_array( $locale['default'][ $field ] ?? null ) ? $locale['default'][ $field ] : array();
		$override = is_array( $locale[ $country ][ $field ] ?? null ) ? $locale[ $country ][ $field ] : array();
		return array_merge( $base, $override );
	}

	/**
	 * Regole di indirizzo per il Paese, nella forma attesa da Validator::company().
	 * La provincia è obbligatoria solo se il Paese ha un elenco di province e WooCommerce la richiede.
	 */
	public static function address_rules( string $country ): array {
		if ( '' === $country || ! self::wc_ready() ) {
			return array();
		}
		$locale = self::wc_locale();
		$rules  = array();
		foreach ( array( 'city' => 'city', 'state' => 'state', 'zip' => 'postcode' ) as $ours => $wc ) {
			$field         = self::locale_field( $locale, $country, $wc );
			$rules[ $ours ] = array(
				'hidden'   => ! empty( $field['hidden'] ),
				'required' => ! empty( $field['required'] ),
			);
		}

		$states = WC()->countries->get_states( $country );
		if ( is_array( $states ) && array() === $states ) {
			$rules['state']['hidden'] = true;
		} elseif ( is_array( $states ) ) {
			$rules['state']['options'] = array_map( 'strval', array_keys( $states ) );
		} else {
			$rules['state']['required'] = false;
		}

		$rules['zip_check'] = static function ( string $zip ) use ( $country ): bool {
			return \WC_Validation::is_postcode( $zip, $country );
		};
		return $rules;
	}

	/** @return array{locale:array<string,mixed>,states:array<string,array<string,string>>} per lo script del form */
	public static function locale_for_js(): array {
		if ( ! self::wc_ready() ) {
			return array( 'locale' => array(), 'states' => array() );
		}
		$slim = array();
		foreach ( self::wc_locale() as $country => $fields ) {
			foreach ( self::ADDRESS_FIELDS as $field ) {
				$conf = is_array( $fields[ $field ] ?? null ) ? $fields[ $field ] : array();
				$conf = array_intersect_key( $conf, array_flip( array( 'label', 'required', 'hidden' ) ) );
				if ( $conf ) {
					$slim[ $country ][ $field ] = $conf;
				}
			}
		}
		$states = array();
		foreach ( (array) WC()->countries->get_states() as $country => $list ) {
			if ( is_array( $list ) ) {
				$states[ (string) $country ] = $list;
			}
		}
		return array( 'locale' => $slim, 'states' => $states );
	}

	public static function is_company( ?\WP_User $user = null ): bool {
		$user = $user ?? wp_get_current_user();
		return $user && in_array( self::ROLE, (array) $user->roles, true );
	}

	public static function keep_companies_out_of_admin(): void {
		if ( wp_doing_ajax() || current_user_can( 'manage_options' ) || ! self::is_company() ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	public static function admin_bar( bool $show ): bool {
		return self::is_company() ? false : $show;
	}

	// ---- Categorie: indicazione "soggetta a vincoli" ----

	private static function constraint_select( string $current ): string {
		$html = '<select name="ita_constraint" id="ita_constraint">';
		foreach ( self::constraint_labels() as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function constraint_help(): string {
		return '<p class="description">' . esc_html__( 'Regolamento art. 4. Per i prodotti fatti fuori dall\'UE in un Paese non equiparato, i vincoli fanno partecipare il prodotto solo se è già nel mercato UE e il campione parte dall\'UE. "Da verificare" fa una domanda all\'azienda e il vincolo scatta solo se risponde sì. Su una categoria vale per le sottocategorie che non hanno un vincolo proprio.', 'ita-entries' ) . '</p>';
	}

	public static function term_add_field(): void {
		echo '<div class="form-field"><label for="ita_constraint">' . esc_html__( 'Vincoli di provenienza', 'ita-entries' ) . '</label>'
			. self::constraint_select( '' ) . self::constraint_help() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
		wp_nonce_field( 'ita_term', 'ita_term_nonce' );
	}

	public static function term_edit_field( \WP_Term $term ): void {
		echo '<tr class="form-field"><th scope="row"><label for="ita_constraint">' . esc_html__( 'Vincoli di provenienza', 'ita-entries' ) . '</label></th><td>'
			. self::constraint_select( self::own_constraint( (int) $term->term_id ) ) . self::constraint_help() . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
		wp_nonce_field( 'ita_term', 'ita_term_nonce' );
	}

	public static function term_save( int $term_id ): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['ita_term_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_term_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_term' ) ) {
			return;
		}
		$value = isset( $_POST['ita_constraint'] ) ? sanitize_key( wp_unslash( $_POST['ita_constraint'] ) ) : '';
		update_term_meta( $term_id, 'ita_constraint', self::sanitize_constraint( $value ) );
		delete_term_meta( $term_id, 'ita_restricted' );
	}

	/**
	 * Miniatura della foto del prodotto. Tag img costruito qui, senza i filtri del tema (lazy load di Avada),
	 * così passa intatto anche dove l'HTML viene ripulito.
	 */
	public static function photo_thumb( int $photo_id, int $size = 48 ): string {
		$url = $photo_id ? wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : false;
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		return '<img class="ita-photo-thumb" src="' . esc_url( $url ) . '" alt="" width="' . $size . '" height="' . $size . '" style="width:' . $size . 'px;height:' . $size . 'px">';
	}

	// ---- Scheda del prodotto nel pannello ----

	public static function add_meta_box(): void {
		add_meta_box( 'ita_entry_data', __( 'Dati del prodotto', 'ita-entries' ), array( self::class, 'render_meta_box' ), self::CPT, 'normal', 'high' );
	}

	public static function render_meta_box( \WP_Post $post ): void {
		if ( current_user_can( self::CAP ) ) {
			Admin::entry_data_box( $post );
			self::change_history( $post->ID );
			return;
		}
		$company = get_user_meta( (int) $post->post_author, 'ita_company_name', true );
		echo '<table class="form-table" role="presentation">';
		self::admin_row( __( 'Azienda', 'ita-entries' ), (string) $company );
		self::admin_row( __( 'Stato', 'ita-entries' ), Messages::status_label( self::status( $post->ID ) ) );
		self::admin_row( __( 'Anno edizione', 'ita-entries' ), (string) get_post_meta( $post->ID, 'ita_edition_year', true ) );
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( 'name' === $field ) {
				continue;
			}
			self::admin_row( Messages::field_label( $field ), self::display_value( $field, get_post_meta( $post->ID, 'ita_' . $field, true ) ) );
		}
		echo '<tr><th scope="row">' . esc_html( Messages::field_label( 'photo' ) ) . '</th><td>';
		$photo = (int) get_post_meta( $post->ID, 'ita_photo_id', true );
		echo $photo ? wp_kses_post( wp_get_attachment_image( $photo, 'thumbnail' ) ) : '&ndash;';
		echo '</td></tr></table>';
		self::change_history( $post->ID );
	}

	public static function display_value( string $field, $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'subcategory_id' === $field && '' !== $value ) {
			return self::category_label( (int) $value );
		}
		if ( in_array( $field, array( 'country_production', 'ship_from_country' ), true ) && '' !== $value ) {
			return self::product_countries()[ $value ] ?? $value;
		}
		if ( in_array( $field, array( 'is_alcoholic', 'animal_or_phyto', 'contains_animal', 'contains_plant', 'eu_import_confirmed', 'eu_ship_confirmed', 'special_equipment' ), true ) ) {
			return Messages::yes_no_label( $value );
		}
		if ( 'refrigeration' === $field ) {
			return Messages::refrigeration_label( $value );
		}
		if ( 'description_lang' === $field ) {
			return Messages::language_label( $value );
		}
		if ( 'consent_name_photo' === $field ) {
			return '1' === $value ? __( 'Sì', 'ita-entries' ) : __( 'No', 'ita-entries' );
		}
		return $value;
	}

	/** Storico delle modifiche alla scheda fatte dall'azienda (campo, prima, dopo). */
	public static function change_history( int $post_id ): void {
		$log = get_post_meta( $post_id, 'ita_change_log', false );
		echo '<h4>' . esc_html__( 'Storico delle modifiche alla scheda', 'ita-entries' ) . '</h4>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'Nessuna modifica registrata (lo storico parte dalla versione 0.10.2 del plugin).', 'ita-entries' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Data', 'ita-entries' ) . '</th><th>' . esc_html__( 'Chi', 'ita-entries' ) . '</th><th>' . esc_html__( 'Campo', 'ita-entries' ) . '</th><th>' . esc_html__( 'Prima', 'ita-entries' ) . '</th><th>' . esc_html__( 'Dopo', 'ita-entries' ) . '</th></tr></thead><tbody>';
		foreach ( array_reverse( $log ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$user = ! empty( $row['by'] ) ? get_userdata( (int) $row['by'] ) : false;
			$when = wp_date( 'd/m/Y H:i', (int) strtotime( (string) ( $row['at'] ?? '' ) ) );
			foreach ( (array) ( $row['changes'] ?? array() ) as $field => $pair ) {
				$label = 'photo' === $field ? Messages::field_label( 'photo' ) : Messages::field_label( (string) $field );
				$old   = 'photo' === $field ? ( '' !== (string) $pair[0] ? __( 'foto precedente', 'ita-entries' ) : '' ) : (string) $pair[0];
				$new   = 'photo' === $field ? __( 'nuova foto', 'ita-entries' ) : (string) $pair[1];
				$who  = ( $user ? $user->display_name : '' ) . ( 'ita' === ( $row['source'] ?? '' ) ? ' (ITA)' : '' );
				echo '<tr><td>' . esc_html( $when . ( ! empty( $row['created'] ) ? ' (' . __( 'creazione', 'ita-entries' ) . ')' : '' ) ) . '</td><td>' . esc_html( $who ) . '</td><td>' . esc_html( $label ) . '</td><td>' . esc_html( mb_strimwidth( $old, 0, 120, '…' ) ) . '</td><td>' . esc_html( mb_strimwidth( $new, 0, 120, '…' ) ) . '</td></tr>';
			}
		}
		echo '</tbody></table>';
	}

	private static function admin_row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . ( '' === $value ? '&ndash;' : esc_html( $value ) ) . '</td></tr>';
	}

	// ---- Scheda utente nel pannello: dati azienda e stato dell'account ----

	/** Campo del profilo azienda modificabile dal gestore: tipo di controllo e opzioni. */
	private static function company_control( string $key, string $value ): string {
		$name = 'ita_company[' . $key . ']';
		$id   = 'ita-company-' . $key;
		if ( 'revenue_bracket' === $key ) {
			$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
			foreach ( array_keys( (array) ( self::pricing_config()['tariffs_cents'] ?? array() ) ) as $code ) {
				$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( Messages::bracket_label( $code ) ) . '</option>';
			}
			return $html . '</select>';
		}
		if ( 'country' === $key ) {
			$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
			foreach ( self::countries() as $code => $label ) {
				$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $html . '</select>';
		}
		if ( 'language' === $key ) {
			return '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">'
				. '<option value="it"' . selected( $value, 'it', false ) . '>' . esc_html( Messages::language_label( 'it' ) ) . '</option>'
				. '<option value="en"' . selected( $value, 'en', false ) . '>' . esc_html( Messages::language_label( 'en' ) ) . '</option></select>';
		}
		if ( 'billing_same' === $key ) {
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="1"' . checked( '0' !== $value, true, false ) . '> ' . esc_html__( 'Fatturazione all\'indirizzo della sede', 'ita-entries' ) . '</label>';
		}
		return '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '">';
	}

	public static function profile_section( \WP_User $user ): void {
		if ( ! current_user_can( self::CAP ) || ! self::is_company( $user ) ) {
			return;
		}
		$status = get_user_meta( $user->ID, 'ita_account_status', true );
		$status = 'social_approved' === $status ? 'social_approved' : 'ordinary';
		$paid   = (int) get_user_meta( $user->ID, 'ita_paid_cents', true );

		echo '<h2>' . esc_html__( 'Dati azienda ITA', 'ita-entries' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Le aziende non possono modificare questi dati: le correzioni le fa ITA da qui. Ogni modifica resta nello storico qui sotto. Cambiare la fascia di fatturato vale per le prossime conferme, non per quanto già pagato.', 'ita-entries' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		foreach ( self::COMPANY_META as $key ) {
			$value = (string) get_user_meta( $user->ID, 'ita_' . $key, true );
			echo '<tr><th scope="row"><label for="ita-company-' . esc_attr( $key ) . '">' . esc_html( Messages::field_label( $key ) ) . '</label></th><td>'
				. self::company_control( $key, $value ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
		}
		self::admin_row( __( 'Totale già versato (€)', 'ita-entries' ), number_format( $paid / 100, 2, ',', '.' ) );
		self::admin_row( __( 'Email confermata', 'ita-entries' ), Mailer::is_verified( $user->ID ) ? __( 'Sì', 'ita-entries' ) : __( 'No', 'ita-entries' ) );
		echo '<tr><th scope="row"><label for="ita_account_status">' . esc_html__( 'Stato dell\'account', 'ita-entries' ) . '</label></th><td>'
			. '<select name="ita_account_status" id="ita_account_status">'
			. '<option value="ordinary"' . selected( $status, 'ordinary', false ) . '>' . esc_html__( 'Ordinario', 'ita-entries' ) . '</option>'
			. '<option value="social_approved"' . selected( $status, 'social_approved', false ) . '>' . esc_html__( 'Social Approved (gratuito)', 'ita-entries' ) . '</option>'
			. '</select></td></tr></table>';
		wp_nonce_field( 'ita_profile_' . $user->ID, 'ita_profile_nonce' );

		Rules::profile_history( $user->ID );

		$log = get_user_meta( $user->ID, 'ita_company_log', false );
		if ( $log ) {
			echo '<h3>' . esc_html__( 'Storico delle modifiche', 'ita-entries' ) . '</h3><ul>';
			foreach ( array_reverse( $log ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$who   = ! empty( $row['by'] ) && get_userdata( (int) $row['by'] ) ? get_userdata( (int) $row['by'] )->display_name : '';
				$parts = array();
				foreach ( (array) ( $row['changes'] ?? array() ) as $field => $pair ) {
					$parts[] = Messages::field_label( (string) $field ) . ': "' . (string) ( $pair[0] ?? '' ) . '" → "' . (string) ( $pair[1] ?? '' ) . '"';
				}
				echo '<li>' . esc_html( wp_date( 'd/m/Y H:i', (int) strtotime( (string) ( $row['at'] ?? '' ) ) ) . ' · ' . $who . ' · ' . implode( '; ', $parts ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	public static function profile_error(): void {
		$msg = get_transient( 'ita_profile_error_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ita_profile_error_' . get_current_user_id() );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( (string) $msg ) . '</p></div>';
		}
	}

	public static function profile_save( int $user_id ): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$nonce = isset( $_POST['ita_profile_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_profile_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ita_profile_' . $user_id ) ) {
			return;
		}
		$changes = array();

		$old_status = get_user_meta( $user_id, 'ita_account_status', true ) === 'social_approved' ? 'social_approved' : 'ordinary';
		$status     = isset( $_POST['ita_account_status'] ) && 'social_approved' === sanitize_text_field( wp_unslash( $_POST['ita_account_status'] ) ) ? 'social_approved' : 'ordinary';
		if ( $status !== $old_status ) {
			update_user_meta( $user_id, 'ita_account_status', $status );
			$changes['account_status'] = array( $old_status, $status );
		}

		$input = isset( $_POST['ita_company'] ) && is_array( $_POST['ita_company'] ) ? wp_unslash( $_POST['ita_company'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanificati campo per campo
		$valid = array(
			'revenue_bracket' => array_keys( (array) ( self::pricing_config()['tariffs_cents'] ?? array() ) ),
			'country'         => array_keys( self::countries() ),
			'language'        => array( 'it', 'en' ),
			'billing_same'    => array( '0', '1' ),
		);
		foreach ( self::COMPANY_META as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$new = sanitize_text_field( (string) $input[ $key ] );
			if ( 'sdi_code' === $key ) {
				$new = strtoupper( str_replace( ' ', '', $new ) );
			}
			if ( 'vat' === $key ) {
				// Stessa normalizzazione della registrazione (prefisso del Paese, niente spazi o punti) e una sola azienda per P.IVA.
				$country = isset( $input['country'] ) ? sanitize_text_field( (string) $input['country'] ) : (string) get_user_meta( $user_id, 'ita_country', true );
				$new     = Validator::normalize_vat( $new, $country );
				$taken   = get_users( array( 'meta_key' => 'ita_vat', 'meta_value' => $new, 'exclude' => array( $user_id ), 'number' => 1, 'fields' => 'ID' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				if ( '' === $new || $taken ) {
					set_transient( 'ita_profile_error_' . get_current_user_id(), $taken ? __( 'Partita IVA non modificata: è già usata da un\'altra azienda.', 'ita-entries' ) : __( 'Partita IVA non modificata: valore vuoto.', 'ita-entries' ), MINUTE_IN_SECONDS );
					continue;
				}
			}
			if ( isset( $valid[ $key ] ) && ! in_array( $new, $valid[ $key ], true ) ) {
				continue;
			}
			$old = (string) get_user_meta( $user_id, 'ita_' . $key, true );
			if ( $new !== $old ) {
				update_user_meta( $user_id, 'ita_' . $key, $new );
				$changes[ $key ] = array( $old, $new );
			}
		}
		if ( $changes ) {
			add_user_meta( $user_id, 'ita_company_log', array( 'at' => gmdate( 'c' ), 'by' => get_current_user_id(), 'changes' => $changes ) );
		}
	}
}
