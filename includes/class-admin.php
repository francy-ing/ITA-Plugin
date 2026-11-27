<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Pannello del gestore: elenco "ITA Iscrizioni" con colonne, filtri e cambio di stato in blocco,
 * riquadro "Stato" nella scheda del prodotto, elenco aziende, impostazioni dell'edizione.
 * Tutto riservato a chi ha la capacità ita_manage (amministratore; in futuro il ruolo gestore).
 */
final class Admin {

	private const BULK_PREFIX = 'ita_set_status_';

	public static function init(): void {
		add_filter( 'manage_' . Data::CPT . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Data::CPT . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filters' ) );
		add_action( 'manage_posts_extra_tablenav', array( self::class, 'assign_select' ) );
		add_action( 'pre_get_posts', array( self::class, 'apply_filters' ) );
		add_filter( 'bulk_actions-edit-' . Data::CPT, array( self::class, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Data::CPT, array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'bulk_notice' ) );
		add_action( 'admin_notices', array( self::class, 'error_notice' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Data::CPT, array( self::class, 'meta_boxes' ) );
		add_action( 'save_post_' . Data::CPT, array( self::class, 'save_status' ), 10, 2 );
		// Scheda del prodotto modificabile da ITA (dopo il pagamento le modifiche passano da ITA), con storico.
		add_action( 'pre_post_update', array( self::class, 'capture_before' ) );
		add_action( 'save_post_' . Data::CPT, array( self::class, 'save_entry_data' ), 5, 2 );
		add_action( 'save_post_' . Data::CPT, array( self::class, 'log_entry_changes' ), 99, 2 );
		add_action( 'post_edit_form_tag', array( self::class, 'form_enctype' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_ita_save_settings', array( self::class, 'save_settings' ) );
		add_action( 'admin_post_ita_save_windows', array( self::class, 'save_windows' ) );
		add_action( 'admin_post_ita_import_categories', array( self::class, 'import_categories' ) );
	}

	private static function can_manage(): bool {
		return current_user_can( Data::CAP );
	}

	// ---- Elenco prodotti ----

	/** Foto, Prodotto, Azienda, Brand, Stato, Anno, Punteggio, Categorie, Inserito il. */
	public static function columns( array $columns ): array {
		unset( $columns['date'] ); // mostrerebbe "Pubblicato", che qui non ha senso
		unset( $columns[ 'taxonomy-' . Data::TAX ] ); // sostituita da "Categoria" (categoria › sottocategoria)
		$columns['ita_created'] = __( 'Inserito il', 'ita-entries' );
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$out['ita_photo'] = __( 'Foto', 'ita-entries' );
			}
			$out[ $key ] = 'title' === $key ? __( 'Prodotto', 'ita-entries' ) : $label;
			if ( 'title' === $key ) {
				$out['ita_company'] = __( 'Azienda', 'ita-entries' );
				$out['ita_brand']   = __( 'Brand', 'ita-entries' );
				$out['ita_category'] = __( 'Categoria', 'ita-entries' );
				$out['ita_code']    = __( 'Codice', 'ita-entries' );
				$out['ita_status']  = __( 'Stato', 'ita-entries' );
				$out['ita_window']  = __( 'Finestra', 'ita-entries' );
				$out['ita_samples'] = __( 'Campioni', 'ita-entries' );
				$out['ita_year']    = __( 'Anno', 'ita-entries' );
				$out['ita_score']   = __( 'Punteggio', 'ita-entries' );
			}
		}
		return $out;
	}

	public static function column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'ita_photo':
				echo Data::photo_thumb( (int) get_post_meta( $post_id, 'ita_photo_id', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_url
				break;
			case 'ita_company':
				$author  = (int) get_post_field( 'post_author', $post_id );
				$company = (string) get_user_meta( $author, 'ita_company_name', true );
				$link    = $author ? get_edit_user_link( $author ) : '';
				$label   = '' !== $company ? $company : '–';
				echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label );
				break;
			case 'ita_category':
				self::dash( Data::category_label( (int) get_post_meta( $post_id, 'ita_subcategory_id', true ) ) );
				break;
			case 'ita_brand':
				self::dash( (string) get_post_meta( $post_id, 'ita_brand', true ) );
				break;
			case 'ita_status':
				$label = Messages::status_label( Data::status( $post_id ) );
				if ( get_post_meta( $post_id, 'ita_free', true ) ) {
					$label .= ' (' . __( 'gratuito', 'ita-entries' ) . ')';
				}
				echo esc_html( $label );
				break;
			case 'ita_code':
				self::dash( (string) get_post_meta( $post_id, 'ita_code', true ) );
				break;
			case 'ita_window':
				self::dash( Data::window_label( (string) get_post_meta( $post_id, 'ita_window', true ) ) );
				break;
			case 'ita_samples':
				self::dash( Samples::last_summary( $post_id ) );
				break;
			case 'ita_year':
				self::dash( (string) get_post_meta( $post_id, 'ita_edition_year', true ) );
				break;
			case 'ita_created':
				echo esc_html( (string) get_the_date( 'd/m/Y', $post_id ) );
				break;
			case 'ita_score':
				self::dash( (string) get_post_meta( $post_id, 'ita_score', true ) );
				break;
		}
	}

	private static function dash( string $value ): void {
		echo esc_html( '' !== $value ? $value : '–' );
	}

	/** Filtri sopra l'elenco: stato e anno dell'edizione. */
	public static function filters( string $post_type ): void {
		if ( Data::CPT !== $post_type ) {
			return;
		}
		$status = isset( $_GET['ita_status'] ) ? sanitize_key( wp_unslash( $_GET['ita_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$year   = isset( $_GET['ita_year'] ) ? absint( $_GET['ita_year'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		echo '<label class="screen-reader-text" for="ita-filter-status">' . esc_html__( 'Filtra per stato', 'ita-entries' ) . '</label>';
		echo '<select name="ita_status" id="ita-filter-status"><option value="">' . esc_html__( 'Tutti gli stati', 'ita-entries' ) . '</option>';
		foreach ( Data::STATUSES as $code ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $status, $code, false ) . '>' . esc_html( Messages::status_label( $code ) ) . '</option>';
		}
		echo '</select>';

		$cat = isset( $_GET['ita_cat'] ) ? absint( $_GET['ita_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$terms = Data::sorted_terms();
		echo '<label class="screen-reader-text" for="ita-filter-cat">' . esc_html__( 'Filtra per categoria', 'ita-entries' ) . '</label><select name="ita_cat" id="ita-filter-cat" style="max-width:260px"><option value="0">' . esc_html__( 'Tutte le categorie', 'ita-entries' ) . '</option>';
		foreach ( $terms as $parent ) {
			if ( $parent->parent ) {
				continue;
			}
			echo '<option value="' . (int) $parent->term_id . '"' . selected( $cat, (int) $parent->term_id, false ) . '>' . esc_html( $parent->name ) . '</option>';
			foreach ( $terms as $child ) {
				if ( (int) $child->parent === (int) $parent->term_id ) {
					echo '<option value="' . (int) $child->term_id . '"' . selected( $cat, (int) $child->term_id, false ) . '>&nbsp;&nbsp;&nbsp;' . esc_html( $child->name ) . '</option>';
				}
			}
		}
		echo '</select>';

		$window = isset( $_GET['ita_window'] ) ? sanitize_text_field( wp_unslash( $_GET['ita_window'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<label class="screen-reader-text" for="ita-filter-window">' . esc_html__( 'Filtra per finestra', 'ita-entries' ) . '</label>';
		echo '<select name="ita_window" id="ita-filter-window"><option value="">' . esc_html__( 'Tutte le finestre', 'ita-entries' ) . '</option>';
		echo '<option value="none"' . selected( $window, 'none', false ) . '>' . esc_html__( 'Senza finestra', 'ita-entries' ) . '</option>';
		foreach ( Data::windows() as $monday ) {
			echo '<option value="' . esc_attr( $monday ) . '"' . selected( $window, $monday, false ) . '>' . esc_html( Data::window_label( $monday ) ) . '</option>';
		}
		echo '</select>';

		echo '<label class="screen-reader-text" for="ita-filter-year">' . esc_html__( 'Filtra per anno', 'ita-entries' ) . '</label>';
		echo '<select name="ita_year" id="ita-filter-year"><option value="">' . esc_html__( 'Tutti gli anni', 'ita-entries' ) . '</option>';
		foreach ( self::years() as $y ) {
			echo '<option value="' . (int) $y . '"' . selected( $year, $y, false ) . '>' . (int) $y . '</option>';
		}
		echo '</select>';
	}

	/** @return list<int> anni di edizione presenti nei prodotti, più quello corrente */
	private static function years(): array {
		global $wpdb;
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", 'ita_edition_year' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$years = array_map( 'intval', (array) $found );
		$years[] = Data::edition_year();
		$years   = array_values( array_unique( array_filter( $years ) ) );
		rsort( $years );
		return $years;
	}

	public static function apply_filters( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Data::CPT !== $query->get( 'post_type' ) ) {
			return;
		}
		$meta   = array();
		$status = isset( $_GET['ita_status'] ) ? sanitize_key( wp_unslash( $_GET['ita_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$year   = isset( $_GET['ita_year'] ) ? absint( $_GET['ita_year'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( in_array( $status, Data::STATUSES, true ) ) {
			$meta[] = array( 'key' => 'ita_status', 'value' => $status );
		}
		if ( $year ) {
			$meta[] = array( 'key' => 'ita_edition_year', 'value' => $year );
		}
		$window = isset( $_GET['ita_window'] ) ? sanitize_text_field( wp_unslash( $_GET['ita_window'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'none' === $window ) {
			$meta[] = array( 'key' => 'ita_window', 'compare' => 'NOT EXISTS' );
		} elseif ( '' !== $window && in_array( $window, Data::windows(), true ) ) {
			$meta[] = array( 'key' => 'ita_window', 'value' => $window );
		}
		if ( $meta ) {
			$query->set( 'meta_query', $meta );
		}
		$cat = isset( $_GET['ita_cat'] ) ? absint( $_GET['ita_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $cat ) {
			$query->set( 'tax_query', array( array( 'taxonomy' => Data::TAX, 'field' => 'term_id', 'terms' => $cat, 'include_children' => true ) ) );
		}
	}

	/** "Imposta stato: …" tra le azioni di gruppo. */
	public static function bulk_actions( array $actions ): array {
		unset( $actions['edit'] ); // "Modifica di massa" cambierebbe autore e visibilità di WordPress, non gli stati ITA
		if ( ! self::can_manage() ) {
			return $actions;
		}
		$actions['ita_assign_window'] = __( 'Assegna la finestra scelta qui accanto →', 'ita-entries' );
		foreach ( Data::MANAGER_STATUSES as $code ) {
			if ( 'excluded' === $code ) {
				continue; // l'esclusione richiede un motivo e un'email: solo dalla scheda del prodotto
			}
			/* translators: %s: stato del prodotto */
			$actions[ self::BULK_PREFIX . $code ] = sprintf( __( 'Imposta stato: %s', 'ita-entries' ), Messages::status_label( $code ) );
		}
		return $actions;
	}

	/** Menu delle settimane accanto alle azioni di gruppo, usato da "Assegna la finestra". */
	public static function assign_select( string $which ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' !== $which || ! $screen || 'edit-' . Data::CPT !== $screen->id || ! self::can_manage() ) {
			return;
		}
		echo '<div class="alignleft actions"><label class="screen-reader-text" for="ita-assign-window">' . esc_html__( 'Settimana da assegnare', 'ita-entries' ) . '</label>';
		echo '<select name="ita_assign_window" id="ita-assign-window"><option value="">' . esc_html__( 'Settimana da assegnare…', 'ita-entries' ) . '</option>';
		foreach ( Data::windows() as $monday ) {
			$status = Data::window_status( $monday );
			$suffix = Windows::OPEN === $status ? '' : ' (' . self::window_status_label( $status ) . ')';
			echo '<option value="' . esc_attr( $monday ) . '"' . ( Windows::OPEN === $status ? '' : ' disabled' ) . '>' . esc_html( Data::window_label( $monday ) . $suffix ) . '</option>';
		}
		echo '</select></div>';
	}

	public static function window_status_label( string $status ): string {
		$labels = array(
			Windows::OPEN      => __( 'aperta', 'ita-entries' ),
			Windows::SUSPENDED => __( 'sospesa', 'ita-entries' ),
			Windows::CLOSED    => __( 'chiusa', 'ita-entries' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Assegna una settimana: solo a prodotti confermati, con finestra già assegnata (cambio) o con
	 * campione non idoneo (reinvio), e solo se la settimana è aperta e adatta alla conservazione.
	 *
	 * @return array{assigned:array<int,list<int>>,skipped:int} prodotti assegnati per azienda e scartati
	 */
	private static function assign_window( array $ids, string $monday ): array {
		$assigned = array();
		$skipped  = 0;
		foreach ( $ids as $id ) {
			$id     = (int) $id;
			$status = Data::status( $id );
			$cold   = (string) get_post_meta( $id, 'ita_refrigeration', true );
			if ( Data::CPT !== get_post_type( $id ) || ! in_array( $status, array( 'confirmed', 'window_assigned', 'sample_invalid' ), true ) || ! Data::window_usable( $monday, $cold ) ) {
				++$skipped;
				continue;
			}
			if ( (string) get_post_meta( $id, 'ita_window', true ) === $monday && 'window_assigned' === $status ) {
				continue; // già lì
			}
			update_post_meta( $id, 'ita_window', $monday );
			Data::set_status( $id, 'window_assigned', 'finestra ' . $monday );
			$assigned[ (int) get_post_field( 'post_author', $id ) ][] = $id;
		}
		foreach ( $assigned as $user_id => $entry_ids ) {
			Mailer::send_window_assigned( (int) $user_id, $entry_ids );
		}
		return array( 'assigned' => $assigned, 'skipped' => $skipped );
	}

	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		if ( 'ita_assign_window' === $action && self::can_manage() ) {
			$monday = isset( $_REQUEST['ita_assign_window'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['ita_assign_window'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce della tabella WordPress
			if ( '' === $monday ) {
				return add_query_arg( 'ita_window_error', 'nowindow', $redirect );
			}
			$result = self::assign_window( $ids, $monday );
			$count  = array_sum( array_map( 'count', $result['assigned'] ) );
			return add_query_arg( array( 'ita_window_done' => $count, 'ita_window_skipped' => $result['skipped'], 'ita_window_week' => $monday ), $redirect );
		}
		if ( 0 !== strpos( $action, self::BULK_PREFIX ) || ! self::can_manage() ) {
			return $redirect;
		}
		$status = substr( $action, strlen( self::BULK_PREFIX ) );
		if ( 'excluded' === $status || ! in_array( $status, Data::MANAGER_STATUSES, true ) ) {
			return $redirect;
		}
		$done = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( Data::CPT === get_post_type( $id ) && Data::status( $id ) !== $status ) {
				Data::set_status( $id, $status, 'gestore, in blocco' );
				++$done;
			}
		}
		return add_query_arg( array( 'ita_bulk_status' => $status, 'ita_bulk_count' => $done ), $redirect );
	}

	public static function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['ita_window_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Scegli prima la settimana nel menu accanto alle azioni di gruppo.', 'ita-entries' ) . '</p></div>';
			return;
		}
		if ( isset( $_GET['ita_window_done'], $_GET['ita_window_week'] ) ) {
			$done    = absint( $_GET['ita_window_done'] );
			$skipped = absint( $_GET['ita_window_skipped'] ?? 0 );
			$week    = Data::window_label( sanitize_text_field( wp_unslash( $_GET['ita_window_week'] ) ) );
			/* translators: 1: numero di prodotti, 2: settimana */
			$text = sprintf( _n( 'Finestra %2$s assegnata a %1$d prodotto; l\'azienda è stata avvisata per email.', 'Finestra %2$s assegnata a %1$d prodotti; le aziende sono state avvisate per email.', $done, 'ita-entries' ), $done, $week );
			if ( $skipped ) {
				/* translators: %d: numero di prodotti */
				$text .= ' ' . sprintf( _n( '%d prodotto non è stato modificato: non è confermato, oppure la settimana non è aperta o non è adatta alla conservazione del prodotto (refrigerati o congelati).', '%d prodotti non sono stati modificati: non sono confermati, oppure la settimana non è aperta o non è adatta alla conservazione dei prodotti (refrigerati o congelati).', $skipped, 'ita-entries' ), $skipped );
			}
			echo '<div class="notice ' . ( $skipped ? 'notice-warning' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
			return;
		}
		// phpcs:enable
		if ( ! isset( $_GET['ita_bulk_status'], $_GET['ita_bulk_count'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$status = sanitize_key( wp_unslash( $_GET['ita_bulk_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$count  = absint( $_GET['ita_bulk_count'] ); // phpcs:ignore WordPress.Security.NonceVerification
		/* translators: 1: numero di prodotti, 2: stato */
		$text = sprintf( _n( '%1$d prodotto portato a "%2$s".', '%1$d prodotti portati a "%2$s".', $count, 'ita-entries' ), $count, Messages::status_label( $status ) );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/** Nell'elenco niente "Modifica rapida": cambierebbe la visibilità di WordPress, che qui non serve. */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( Data::CPT === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	// ---- Scheda del prodotto ----

	/** Il riquadro "Pubblica" di WordPress (visibilità, data) è sostituito dal riquadro "Stato". */
	public static function meta_boxes(): void {
		remove_meta_box( 'submitdiv', Data::CPT, 'side' );
		// La categoria si legge nei "Dati del prodotto"; il riquadro di WordPress la cambierebbe solo a metà.
		remove_meta_box( Data::TAX . 'div', Data::CPT, 'side' );
		add_meta_box( 'ita_status_box', __( 'Stato', 'ita-entries' ), array( self::class, 'status_box' ), Data::CPT, 'side', 'high' );
	}

	public static function status_box( \WP_Post $post ): void {
		$current = Data::status( $post->ID );
		wp_nonce_field( 'ita_status_' . $post->ID, 'ita_status_nonce' );
		echo '<input type="hidden" name="post_status" value="publish">';
		echo '<p><strong>' . esc_html__( 'Stato attuale', 'ita-entries' ) . ':</strong> ' . esc_html( Messages::status_label( $current ) ) . '</p>';
		$code = (string) get_post_meta( $post->ID, 'ita_code', true );
		if ( '' !== $code ) {
			echo '<p><strong>' . esc_html__( 'Codice', 'ita-entries' ) . ':</strong> ' . esc_html( $code ) . '</p>';
		}
		$window = (string) get_post_meta( $post->ID, 'ita_window', true );
		if ( self::can_manage() && in_array( $current, array( 'confirmed', 'window_assigned', 'sample_invalid' ), true ) ) {
			$cold = (string) get_post_meta( $post->ID, 'ita_refrigeration', true );
			echo '<p><label for="ita-window-select">' . esc_html__( 'Finestra di spedizione', 'ita-entries' ) . '</label><br><select name="ita_new_window" id="ita-window-select" style="width:100%">';
			echo '<option value="">' . esc_html( '' !== $window ? Data::window_label( $window ) . ' (' . __( 'attuale', 'ita-entries' ) . ')' : __( '— Nessuna —', 'ita-entries' ) ) . '</option>';
			foreach ( Data::windows() as $monday ) {
				if ( $monday !== $window && Data::window_usable( $monday, $cold ) ) {
					echo '<option value="' . esc_attr( $monday ) . '">' . esc_html( Data::window_label( $monday ) ) . '</option>';
				}
			}
			echo '</select></p>';
		} elseif ( '' !== $window ) {
			echo '<p><strong>' . esc_html__( 'Finestra', 'ita-entries' ) . ':</strong> ' . esc_html( Data::window_label( $window ) ) . '</p>';
		}
		if ( self::can_manage() ) {
			echo '<p><label for="ita-status-select">' . esc_html__( 'Cambia stato', 'ita-entries' ) . '</label><br><select name="ita_new_status" id="ita-status-select" style="width:100%">';
			echo '<option value="">' . esc_html__( '— Nessun cambio —', 'ita-entries' ) . '</option>';
			foreach ( Data::MANAGER_STATUSES as $code ) {
				if ( $code !== $current ) {
					echo '<option value="' . esc_attr( $code ) . '">' . esc_html( Messages::status_label( $code ) ) . '</option>';
				}
			}
			echo '</select></p>';
			// Esclusione: motivo obbligatorio, inviato all'azienda per email nella sua lingua.
			$lang = Mailer::user_language( (int) $post->post_author );
			echo '<div id="ita-exclusion" hidden><p><label for="ita-exclusion-reason"><strong>' . esc_html__( 'Motivo dell\'esclusione', 'ita-entries' ) . '</strong></label><br>';
			echo '<textarea name="ita_exclusion_reason" id="ita-exclusion-reason" rows="4" style="width:100%"></textarea></p>';
			/* translators: %s: lingua dell'azienda */
			echo '<p class="description">' . esc_html( sprintf( __( 'Obbligatorio. Viene inviato all\'azienda per email così come lo scrivi. Lingua dell\'azienda: %s.', 'ita-entries' ), Messages::language_label( $lang ) ) ) . '</p></div>';
			$reason = (string) get_post_meta( $post->ID, 'ita_exclusion_reason', true );
			if ( 'excluded' === $current && '' !== $reason ) {
				echo '<p><strong>' . esc_html__( 'Motivo dell\'esclusione', 'ita-entries' ) . ':</strong><br>' . nl2br( esc_html( $reason ) ) . '</p>';
			}
			echo '<script>(function(){var s=document.getElementById("ita-status-select"),b=document.getElementById("ita-exclusion");if(!s||!b){return;}function u(){b.hidden=s.value!=="excluded";}s.addEventListener("change",u);u();}());</script>';
			echo '<p class="description">' . esc_html__( 'Il cambio a mano non registra pagamenti: per gli incassi si usa l\'ordine in WooCommerce.', 'ita-entries' ) . '</p>';
		}
		if ( self::can_manage() ) {
			// Regolamento, art. 6: ITA può riclassificare il prodotto prima della valutazione.
			$current_sub = (int) get_post_meta( $post->ID, 'ita_subcategory_id', true );
			$terms       = Data::sorted_terms();
			echo '<p><label for="ita-reclassify">' . esc_html__( 'Categoria (riclassifica)', 'ita-entries' ) . '</label><br><select name="ita_reclassify" id="ita-reclassify" style="width:100%"><option value="">' . esc_html__( '— Nessun cambio —', 'ita-entries' ) . '</option>';
			foreach ( $terms as $parent ) {
				if ( $parent->parent ) {
					continue;
				}
				echo '<optgroup label="' . esc_attr( $parent->name ) . '">';
				foreach ( $terms as $child ) {
					if ( (int) $child->parent === (int) $parent->term_id && Data::term_canonical( (int) $child->term_id ) !== $current_sub ) {
						echo '<option value="' . (int) $child->term_id . '">' . esc_html( $child->name ) . '</option>';
					}
				}
				echo '</optgroup>';
			}
			echo '</select></p>';
		}
		echo '<p><input type="submit" name="save" class="button button-primary" value="' . esc_attr__( 'Salva', 'ita-entries' ) . '"></p>';
		$trash = get_delete_post_link( $post->ID );
		if ( $trash ) {
			echo '<p><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( $trash ) . '">' . esc_html__( 'Sposta nel cestino', 'ita-entries' ) . '</a></p>';
		}
		self::status_history( $post->ID );
	}

	/** Storico degli stati, dal più recente. */
	private static function status_history( int $post_id ): void {
		$log = get_post_meta( $post_id, 'ita_status_log', false );
		if ( ! $log ) {
			return;
		}
		echo '<hr><p><strong>' . esc_html__( 'Storico', 'ita-entries' ) . '</strong></p><ul style="margin:0">';
		foreach ( array_reverse( $log ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$when = isset( $row['at'] ) ? wp_date( 'd/m/Y H:i', (int) strtotime( (string) $row['at'] ) ) : '';
			$user = ! empty( $row['by'] ) ? get_userdata( (int) $row['by'] ) : false;
			$who  = $user ? $user->display_name : __( 'sistema', 'ita-entries' );
			$text = $when . ' · ' . Messages::status_label( (string) ( $row['to'] ?? '' ) ) . ' · ' . $who;
			if ( ! empty( $row['note'] ) ) {
				$text .= ' (' . $row['note'] . ')';
			}
			echo '<li style="font-size:12px">' . esc_html( $text ) . '</li>';
		}
		echo '</ul>';
	}

	public static function save_status( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$nonce = isset( $_POST['ita_status_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_status_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'ita_status_' . $post_id ) || ! self::can_manage() ) {
			return;
		}
		$reclass = isset( $_POST['ita_reclassify'] ) ? absint( $_POST['ita_reclassify'] ) : 0;
		if ( $reclass ) {
			self::reclassify( $post_id, Data::term_canonical( $reclass ) );
		}
		$window = isset( $_POST['ita_new_window'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_new_window'] ) ) : '';
		if ( '' !== $window ) {
			self::assign_window( array( $post_id ), $window );
		}
		$new = isset( $_POST['ita_new_status'] ) ? sanitize_key( wp_unslash( $_POST['ita_new_status'] ) ) : '';
		if ( 'excluded' === $new ) {
			$reason = isset( $_POST['ita_exclusion_reason'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['ita_exclusion_reason'] ) ) ) : '';
			if ( '' === $reason ) {
				set_transient( 'ita_admin_error_' . get_current_user_id(), __( 'Prodotto non escluso: scrivi il motivo dell\'esclusione.', 'ita-entries' ), 60 );
				return;
			}
			self::exclude( $post_id, $reason );
		} elseif ( in_array( $new, Data::MANAGER_STATUSES, true ) ) {
			Data::set_status( $post_id, $new, 'gestore' );
		}
	}

	// ---- Dati del prodotto modificabili da ITA ----

	/** @var array<int,array<string,string>> scheda prima del salvataggio, per lo storico */
	private static array $before = array();

	private const TEXT_FIELDS = array(
		'brand' => 100, 'producer' => 150, 'allergens' => 500, 'storage_temperature' => 60, 'abv' => 10,
		'equipment_notes' => 500, 'shelf_life' => 80,
	);
	private const TEXTAREA_FIELDS = array( 'description', 'ingredients', 'usage_notes' );
	private const YES_NO_FIELDS   = array( 'is_alcoholic', 'special_equipment', 'contains_animal', 'contains_plant', 'eu_import_confirmed', 'eu_ship_confirmed' );

	public static function form_enctype( \WP_Post $post ): void {
		if ( Data::CPT === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function capture_before( int $post_id ): void {
		if ( Data::CPT === get_post_type( $post_id ) && ! isset( self::$before[ $post_id ] ) ) {
			self::$before[ $post_id ] = Entries::snapshot( $post_id );
		}
	}

	/** Riquadro "Dati del prodotto" per il gestore: tutti i campi modificabili. */
	public static function entry_data_box( \WP_Post $post ): void {
		$id    = $post->ID;
		$meta  = static fn( string $k ): string => (string) get_post_meta( $id, 'ita_' . $k, true );
		$owner = (int) $post->post_author;
		wp_nonce_field( 'ita_entry_data_' . $id, 'ita_entry_data_nonce' );
		echo '<p class="description">' . esc_html__( 'Dopo il pagamento l\'azienda non può più modificare la scheda: le correzioni le fa ITA da qui. Ogni modifica finisce nello storico qui sotto. Il nome si cambia nel titolo in alto, la categoria con "Riclassifica" nel riquadro Stato.', 'ita-entries' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		$row = static function ( string $field, string $control ): void {
			echo '<tr><th scope="row"><label for="ita-adm-' . esc_attr( $field ) . '">' . esc_html( Messages::field_label( $field ) ) . '</label></th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- controlli costruiti con esc_*
		};
		$select = static function ( string $field, array $options, string $value ): string {
			$html = '<select name="ita_data[' . esc_attr( $field ) . ']" id="ita-adm-' . esc_attr( $field ) . '"><option value="">&ndash;</option>';
			foreach ( $options as $k => $label ) {
				$html .= '<option value="' . esc_attr( (string) $k ) . '"' . selected( $value, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $html . '</select>';
		};

		echo '<tr><th scope="row">' . esc_html__( 'Azienda', 'ita-entries' ) . '</th><td>' . esc_html( (string) get_user_meta( $owner, 'ita_company_name', true ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Anno edizione', 'ita-entries' ) . '</th><td>' . esc_html( $meta( 'edition_year' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html( Messages::field_label( 'subcategory_id' ) ) . '</th><td>' . esc_html( Data::category_label( (int) $meta( 'subcategory_id' ) ) ) . '</td></tr>';

		$yes_no = array( 'yes' => Messages::yes_no_label( 'yes' ), 'no' => Messages::yes_no_label( 'no' ) );
		$order  = array( 'brand', 'producer', 'description', 'description_lang', 'ingredients', 'allergens', 'usage_notes', 'special_equipment', 'equipment_notes',
			'refrigeration', 'storage_temperature', 'shelf_life', 'is_alcoholic', 'abv', 'country_production', 'contains_animal', 'contains_plant',
			'eu_import_confirmed', 'eu_ship_confirmed', 'ship_from_country' );
		foreach ( $order as $field ) {
			$value = $meta( $field );
			if ( isset( self::TEXT_FIELDS[ $field ] ) ) {
				$row( $field, '<input type="text" class="regular-text" name="ita_data[' . esc_attr( $field ) . ']" id="ita-adm-' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) self::TEXT_FIELDS[ $field ] . '">' );
			} elseif ( in_array( $field, self::TEXTAREA_FIELDS, true ) ) {
				$row( $field, '<textarea class="large-text" rows="3" name="ita_data[' . esc_attr( $field ) . ']" id="ita-adm-' . esc_attr( $field ) . '">' . esc_textarea( $value ) . '</textarea>' );
			} elseif ( in_array( $field, self::YES_NO_FIELDS, true ) ) {
				$row( $field, $select( $field, $yes_no, $value ) );
			} elseif ( 'description_lang' === $field ) {
				$row( $field, $select( $field, array( 'it' => Messages::language_label( 'it' ), 'en' => Messages::language_label( 'en' ) ), $value ) );
			} elseif ( 'refrigeration' === $field ) {
				$row( $field, $select( $field, array_combine( Validator::REFRIGERATION, array_map( array( Messages::class, 'refrigeration_label' ), Validator::REFRIGERATION ) ), $value ) );
			} else { // Paesi
				$row( $field, $select( $field, Data::product_countries(), $value ) );
			}
		}
		$consent = '1' === $meta( 'consent_name_photo' );
		echo '<tr><th scope="row">' . esc_html( Messages::field_label( 'consent_name_photo' ) ) . '</th><td><label><input type="checkbox" name="ita_data[consent_name_photo]" value="1"' . checked( $consent, true, false ) . '> ' . esc_html__( 'Sì', 'ita-entries' ) . '</label></td></tr>';
		$photo = (int) $meta( 'photo_id' );
		echo '<tr><th scope="row"><label for="ita-adm-photo">' . esc_html( Messages::field_label( 'photo' ) ) . '</label></th><td>';
		echo $photo ? wp_kses_post( wp_get_attachment_image( $photo, 'thumbnail' ) ) . '<br>' : '';
		echo '<input type="file" name="photo" id="ita-adm-photo" accept="image/jpeg,image/png,image/webp"><p class="description">' . esc_html__( 'Solo per sostituirla. JPG, PNG o WebP, massimo 5 MB.', 'ita-entries' ) . '</p></td></tr>';
		echo '</table>';
		echo '<h4>' . esc_html__( 'Ammissibilità', 'ita-entries' ) . '</h4><p>';
		$check = Validator::entry( Entries::raw_values( $id ), Data::entry_rules(), true, $photo > 0 );
		$notice = Messages::eligibility_notice( $check['eligibility'] );
		echo '' !== $notice ? esc_html( $notice ) : esc_html__( 'Nessun vincolo di provenienza o condizioni soddisfatte.', 'ita-entries' );
		echo '</p>';
	}

	public static function save_entry_data( int $post_id, \WP_Post $post ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! self::can_manage() ) {
			return;
		}
		$nonce = isset( $_POST['ita_entry_data_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_entry_data_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'ita_entry_data_' . $post_id ) ) {
			return;
		}
		$posted = isset( $_POST['ita_data'] ) && is_array( $_POST['ita_data'] ) ? wp_unslash( $_POST['ita_data'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- controllati dal Validator
		$in     = Entries::raw_values( $post_id );
		foreach ( array_merge( array_keys( self::TEXT_FIELDS ), self::TEXTAREA_FIELDS, self::YES_NO_FIELDS, array( 'description_lang', 'refrigeration', 'country_production', 'ship_from_country' ) ) as $field ) {
			$in[ $field ] = isset( $posted[ $field ] ) && is_scalar( $posted[ $field ] ) ? (string) $posted[ $field ] : '';
		}
		$in['consent_name_photo'] = empty( $posted['consent_name_photo'] ) ? '' : '1';
		$in['name']               = $post->post_title;

		$result = Validator::entry( $in, Data::entry_rules(), false, true );
		if ( $result['errors'] ) {
			$labels = array_map( array( Messages::class, 'field_label' ), array_keys( $result['errors'] ) );
			/* translators: %s: elenco dei campi */
			set_transient( 'ita_admin_error_' . get_current_user_id(), sprintf( __( 'Dati del prodotto non salvati, controlla: %s.', 'ita-entries' ), implode( ', ', $labels ) ), 60 );
			return;
		}
		foreach ( Validator::ENTRY_FIELDS as $field ) {
			if ( in_array( $field, array( 'name', 'subcategory_id' ), true ) || ! array_key_exists( $field, $in ) ) {
				continue;
			}
			$value = $result['clean'][ $field ];
			update_post_meta( $post_id, 'ita_' . $field, is_bool( $value ) ? ( $value ? '1' : '0' ) : $value );
		}

		list( $photo_id, $photo_error ) = Entries::upload_photo( $post_id );
		if ( '' !== $photo_error ) {
			set_transient( 'ita_admin_error_' . get_current_user_id(), Messages::error( $photo_error ), 60 );
		} elseif ( $photo_id ) {
			$old = (int) get_post_meta( $post_id, 'ita_photo_id', true );
			update_post_meta( $post_id, 'ita_photo_id', $photo_id );
			Entries::log_changes( $post_id, array( 'photo' => $old ? (string) $old : '' ), array( 'photo' => (string) $photo_id ), false, 'ita' );
			if ( $old && $old !== $photo_id ) {
				wp_delete_attachment( $old, true );
			}
		}
	}

	/** Storico: confronta la scheda prima e dopo il salvataggio dal pannello (titolo, campi, categoria). */
	public static function log_entry_changes( int $post_id, \WP_Post $post ): void {
		if ( ! isset( self::$before[ $post_id ] ) || ! self::can_manage() ) {
			return;
		}
		$before = self::$before[ $post_id ];
		unset( self::$before[ $post_id ] );
		Entries::log_changes( $post_id, $before, Entries::snapshot( $post_id ), false, 'ita' );
	}

	/** Errore rimasto da un salvataggio (es. esclusione senza motivo). */
	public static function error_notice(): void {
		$key = 'ita_admin_error_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_string( $msg ) && '' !== $msg ) {
			delete_transient( $key );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
	}

	/** Esclusione da parte di ITA: stato, motivo nello storico e sulla scheda, email all'azienda. */
	private static function exclude( int $post_id, string $reason ): void {
		update_post_meta( $post_id, 'ita_exclusion_reason', $reason );
		update_post_meta( $post_id, 'ita_excluded_at', gmdate( 'c' ) );
		Data::set_status( $post_id, 'excluded', 'escluso da ITA. Motivo: ' . $reason );
		Mailer::send_excluded( (int) get_post_field( 'post_author', $post_id ), $post_id, $reason );
	}

	/** Cambia la sottocategoria (e la categoria) del prodotto e lo scrive nello storico. */
	private static function reclassify( int $post_id, int $sub_id ): void {
		$term = get_term( $sub_id, Data::TAX );
		if ( ! $term instanceof \WP_Term || ! $term->parent ) {
			return;
		}
		$old = (int) get_post_meta( $post_id, 'ita_subcategory_id', true );
		if ( $old === $sub_id ) {
			return;
		}
		$before = Data::category_label( $old );
		update_post_meta( $post_id, 'ita_subcategory_id', $sub_id );
		wp_set_object_terms( $post_id, array( $sub_id, (int) $term->parent ), Data::TAX );
		$status = Data::status( $post_id );
		add_post_meta(
			$post_id,
			'ita_status_log',
			array(
				'at'   => gmdate( 'c' ),
				'from' => $status,
				'to'   => $status,
				'by'   => get_current_user_id(),
				'note' => 'riclassificato da ITA: ' . ( '' !== $before ? $before : '–' ) . ' → ' . Data::category_label( $sub_id ),
			)
		);
	}

	// ---- Menu: Aziende e Impostazioni ----

	public static function menu(): void {
		$parent = 'edit.php?post_type=' . Data::CPT;
		add_submenu_page( $parent, __( 'Aziende', 'ita-entries' ), __( 'Aziende', 'ita-entries' ), Data::CAP, 'ita-companies', array( self::class, 'companies_page' ) );
		add_submenu_page( $parent, __( 'Finestre di spedizione', 'ita-entries' ), __( 'Finestre', 'ita-entries' ), Data::CAP, 'ita-windows', array( self::class, 'windows_page' ) );
		$hook = add_submenu_page( $parent, __( 'Impostazioni ITA', 'ita-entries' ), __( 'Impostazioni', 'ita-entries' ), Data::CAP, 'ita-settings', array( self::class, 'settings_page' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, static function (): void {
				add_action( 'admin_enqueue_scripts', array( self::class, 'settings_assets' ) );
			} );
		}
	}

	/** Elenco delle aziende iscritte, con i numeri dell'edizione scelta. */
	public static function companies_page(): void {
		$year  = isset( $_GET['ita_year'] ) ? absint( $_GET['ita_year'] ) : Data::edition_year(); // phpcs:ignore WordPress.Security.NonceVerification
		$users = get_users( array( 'role' => Data::ROLE, 'orderby' => 'registered', 'order' => 'DESC' ) );

		$counts = array();
		$posts  = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => 'ita_edition_year', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $year, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $posts as $id ) {
			$author = (int) get_post_field( 'post_author', $id );
			$key    = 'draft' === Data::status( $id ) ? 'draft' : ( 'awaiting_payment' === Data::status( $id ) ? 'awaiting' : 'confirmed' );
			$counts[ $author ][ $key ] = ( $counts[ $author ][ $key ] ?? 0 ) + 1;
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Aziende iscritte', 'ita-entries' ) . '</h1>';
		echo '<form method="get"><input type="hidden" name="post_type" value="' . esc_attr( Data::CPT ) . '"><input type="hidden" name="page" value="ita-companies">';
		echo '<label for="ita-companies-year">' . esc_html__( 'Prodotti dell\'edizione', 'ita-entries' ) . '</label> <select name="ita_year" id="ita-companies-year" onchange="this.form.submit()">';
		foreach ( self::years() as $y ) {
			echo '<option value="' . (int) $y . '"' . selected( $year, $y, false ) . '>' . (int) $y . '</option>';
		}
		echo '</select></form>';
		/* translators: %d: numero di aziende */
		echo '<p>' . esc_html( sprintf( _n( '%d azienda registrata.', '%d aziende registrate.', count( $users ), 'ita-entries' ), count( $users ) ) ) . ' ' . esc_html__( 'Il totale versato è quello complessivo dell\'azienda.', 'ita-entries' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Ragione sociale', 'ita-entries' ), __( 'Partita IVA', 'ita-entries' ), __( 'Paese', 'ita-entries' ), __( 'Email', 'ita-entries' ), __( 'Fascia', 'ita-entries' ), __( 'Bozze', 'ita-entries' ), __( 'In attesa di pagamento', 'ita-entries' ), __( 'Confermati', 'ita-entries' ), __( 'Totale versato', 'ita-entries' ), __( 'Account', 'ita-entries' ), __( 'Registrata il', 'ita-entries' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $users ) {
			echo '<tr><td colspan="11">' . esc_html__( 'Nessuna azienda registrata.', 'ita-entries' ) . '</td></tr>';
		}
		$countries = Data::countries();
		foreach ( $users as $user ) {
			$m       = static fn( string $k ): string => (string) get_user_meta( $user->ID, 'ita_' . $k, true );
			$c       = $counts[ $user->ID ] ?? array();
			$social  = 'social_approved' === $m( 'account_status' );
			$country = $m( 'country' );
			$cells   = array(
				'<a href="' . esc_url( (string) get_edit_user_link( $user->ID ) ) . '"><strong>' . esc_html( '' !== $m( 'company_name' ) ? $m( 'company_name' ) : $user->display_name ) . '</strong></a>',
				esc_html( $m( 'vat' ) ),
				esc_html( $countries[ $country ] ?? $country ),
				'<a href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>' . ( Mailer::is_verified( $user->ID ) ? '' : '<br><em>' . esc_html__( 'da confermare', 'ita-entries' ) . '</em>' ),
				esc_html( Messages::bracket_label( $m( 'revenue_bracket' ) ) ),
				(string) (int) ( $c['draft'] ?? 0 ),
				(string) (int) ( $c['awaiting'] ?? 0 ),
				(string) (int) ( $c['confirmed'] ?? 0 ),
				esc_html( Messages::money( (int) $m( 'paid_cents' ) ) ),
				esc_html( $social ? __( 'Social Approved', 'ita-entries' ) : __( 'Ordinario', 'ita-entries' ) ),
				esc_html( wp_date( 'd/m/Y', (int) strtotime( $user->user_registered . ' UTC' ) ) ),
			);
			echo '<tr><td>' . implode( '</td><td>', $cells ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- celle già escapate
		}
		echo '</tbody></table></div>';
	}

	/** Finestre settimanali: stato (aperta, sospesa, chiusa) e quanti prodotti vi sono assegnati. */
	public static function windows_page(): void {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value AS w, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY meta_value", 'ita_window' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['w'] ] = (int) $row['n'];
		}
		$blocks = Data::cold_blocks();

		echo '<div class="wrap"><h1>' . esc_html__( 'Finestre di spedizione', 'ita-entries' ) . '</h1>';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Finestre salvate.', 'ita-entries' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Una finestra per settimana, dal lunedì al venerdì, dall\'apertura alla chiusura indicate nelle Impostazioni. Una finestra sospesa o chiusa non si può più assegnare; i prodotti già assegnati restano dove sono. I refrigerati non si assegnano nelle settimane del loro periodo di blocco (di norma giugno-agosto), i congelati nelle settimane del loro (di norma aprile-ottobre): date nelle Impostazioni.', 'ita-entries' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ita_save_windows">';
		wp_nonce_field( 'ita_save_windows', 'ita_windows_nonce' );
		echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th>' . esc_html__( 'Settimana', 'ita-entries' ) . '</th><th>' . esc_html__( 'Stato', 'ita-entries' ) . '</th><th>' . esc_html__( 'Prodotti assegnati', 'ita-entries' ) . '</th><th>' . esc_html__( 'Note', 'ita-entries' ) . '</th></tr></thead><tbody>';
		foreach ( Data::windows() as $monday ) {
			$status = Data::window_status( $monday );
			$link   = add_query_arg( array( 'post_type' => Data::CPT, 'ita_window' => $monday ), admin_url( 'edit.php' ) );
			$count  = $counts[ $monday ] ?? 0;
			echo '<tr><td>' . esc_html( Data::window_label( $monday ) ) . '</td><td><select name="windows[' . esc_attr( $monday ) . ']" aria-label="' . esc_attr( Data::window_label( $monday ) ) . '">';
			foreach ( Windows::STATUSES as $st ) {
				echo '<option value="' . esc_attr( $st ) . '"' . selected( $status, $st, false ) . '>' . esc_html( ucfirst( self::window_status_label( $st ) ) ) . '</option>';
			}
			echo '</select></td><td>' . ( $count ? '<a href="' . esc_url( $link ) . '">' . (int) $count . '</a>' : '0' ) . '</td>';
			$no = Windows::excluded( $monday, $blocks );
			if ( 2 === count( $no ) ) {
				$note = __( 'Solo temperatura ambiente', 'ita-entries' );
			} elseif ( array( 'freezer' ) === $no ) {
				$note = __( 'Niente congelati', 'ita-entries' );
			} elseif ( array( 'fridge' ) === $no ) {
				$note = __( 'Niente refrigerati', 'ita-entries' );
			} else {
				$note = '';
			}
			echo '<td>' . esc_html( $note ) . '</td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Salva finestre', 'ita-entries' ) );
		echo '</form></div>';
	}

	public static function save_windows(): void {
		$nonce = isset( $_POST['ita_windows_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_windows_nonce'] ) ) : '';
		if ( ! self::can_manage() || ! wp_verify_nonce( $nonce, 'ita_save_windows' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$input = isset( $_POST['windows'] ) && is_array( $_POST['windows'] ) ? wp_unslash( $_POST['windows'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- controllati sotto
		$valid = Data::windows();
		$store = array();
		foreach ( $input as $monday => $status ) {
			if ( in_array( (string) $monday, $valid, true ) && in_array( (string) $status, Windows::STATUSES, true ) && Windows::OPEN !== $status ) {
				$store[ (string) $monday ] = (string) $status; // si salvano solo le eccezioni: tutto il resto è aperto
			}
		}
		update_option( 'ita_entries_windows', $store, false );
		wp_safe_redirect( add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-windows', 'updated' => 1 ), admin_url( 'edit.php' ) ) );
		exit;
	}

	/** Selettori dei Paesi con ricerca: si usano gli script di WooCommerce già presenti nel pannello. */
	public static function settings_assets(): void {
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	private static function euro( int $cents ): string {
		return number_format( $cents / 100, 2, '.', '' );
	}

	private static function countries_select( string $name, array $selected, array $all ): string {
		$html = '<select name="' . esc_attr( $name ) . '[]" multiple class="wc-enhanced-select" style="width:100%;max-width:640px" data-placeholder="' . esc_attr__( 'Scegli i Paesi', 'ita-entries' ) . '">';
		foreach ( $all as $code => $label ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . ( in_array( $code, $selected, true ) ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function settings_page(): void {
		$uid    = get_current_user_id();
		$errors = get_transient( 'ita_settings_errors_' . $uid );
		delete_transient( 'ita_settings_errors_' . $uid );
		$saved  = isset( $_GET['updated'] ); // phpcs:ignore WordPress.Security.NonceVerification

		$pricing   = Data::pricing_config();
		$discounts = array_values( (array) ( $pricing['discounts'] ?? array() ) );
		$countries = Data::product_countries();

		echo '<div class="wrap"><h1>' . esc_html__( 'Impostazioni ITA', 'ita-entries' ) . '</h1>';
		if ( is_array( $errors ) && $errors ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Alcune impostazioni non sono state salvate:', 'ita-entries' ) . '</strong></p><ul>';
			foreach ( $errors as $error ) {
				echo '<li>' . esc_html( (string) $error ) . '</li>';
			}
			echo '</ul></div>';
		} elseif ( $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Impostazioni salvate.', 'ita-entries' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Le modifiche valgono da subito per le nuove conferme. Quanto le aziende hanno già confermato o pagato non cambia.', 'ita-entries' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ita_save_settings">';
		wp_nonce_field( 'ita_save_settings', 'ita_settings_nonce' );

		// Edizione e date.
		echo '<h2>' . esc_html__( 'Edizione e date', 'ita-entries' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ita-edition-year">' . esc_html__( 'Anno dell\'edizione', 'ita-entries' ) . '</label></th><td>';
		echo '<input type="number" min="2028" max="2100" step="1" name="edition_year" id="ita-edition-year" value="' . (int) Data::edition_year() . '" class="small-text">';
		echo '<p class="description">' . esc_html__( 'Edizione a cui vengono assegnati i nuovi account, prodotti e ordini. Si cambia quando si apre una nuova edizione; i dati già registrati mantengono il loro anno.', 'ita-entries' ) . '</p></td></tr>';
		$dates = array(
			'windows_start'         => array( __( 'Prima finestra di spedizione da', 'ita-entries' ), __( 'Di solito il giorno di apertura delle iscrizioni.', 'ita-entries' ) ),
			'cold_block_start'      => array( __( 'Niente refrigerati dal', 'ita-entries' ), __( 'Inizio del periodo in cui non si spediscono prodotti refrigerati (regolamento art. 16: finestre 7 gennaio-31 maggio e 1 settembre-26 novembre).', 'ita-entries' ) ),
			'cold_block_end'        => array( __( 'Niente refrigerati fino al', 'ita-entries' ), __( 'Fine del periodo senza refrigerati.', 'ita-entries' ) ),
			'freezer_block_start'   => array( __( 'Niente congelati dal', 'ita-entries' ), __( 'Inizio del periodo in cui non si spediscono prodotti congelati (regolamento art. 17: finestre 7 gennaio-31 marzo e 1-26 novembre).', 'ita-entries' ) ),
			'freezer_block_end'     => array( __( 'Niente congelati fino al', 'ita-entries' ), __( 'Fine del periodo senza congelati.', 'ita-entries' ) ),
			'free_deadline'         => array( __( 'Prodotto gratuito: conferma entro', 'ita-entries' ), __( 'Chi conferma il primo prodotto entro questo giorno lo ha gratis. Dal giorno dopo si paga anche il primo.', 'ita-entries' ) ),
			'free_sample_deadline'  => array( __( 'Prodotto gratuito: campione entro', 'ita-entries' ), __( 'Il campione del prodotto gratuito deve arrivare entro questo giorno, altrimenti la gratuità scade.', 'ita-entries' ) ),
			'final_sample_deadline' => array( __( 'Chiusura iscrizioni e arrivo campioni', 'ita-entries' ), __( 'Ultimo giorno per iscriversi e per far arrivare i campioni.', 'ita-entries' ) ),
		);
		foreach ( $dates as $key => $text ) {
			echo '<tr><th scope="row"><label for="ita-' . esc_attr( $key ) . '">' . esc_html( $text[0] ) . '</label></th><td>';
			echo '<input type="date" name="dates[' . esc_attr( $key ) . ']" id="ita-' . esc_attr( $key ) . '" value="' . esc_attr( substr( Data::date_setting( $key ), 0, 10 ) ) . '">';
			echo '<p class="description">' . esc_html( $text[1] ) . '</p></td></tr>';
		}
		echo '</table>';

		// Spedizione.
		echo '<h2>' . esc_html__( 'Spedizione dei campioni', 'ita-entries' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ita-ship-address">' . esc_html__( 'Indirizzo di consegna', 'ita-entries' ) . '</label></th><td><textarea name="shipping[address]" id="ita-ship-address" rows="4" class="large-text">' . esc_textarea( Data::shipping_setting( 'address' ) ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Compare nell\'email della finestra assegnata e nel foglio di spedizione.', 'ita-entries' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ita-ship-instructions">' . esc_html__( 'Istruzioni per il pacco', 'ita-entries' ) . '</label></th><td><textarea name="shipping[instructions]" id="ita-ship-instructions" rows="5" class="large-text">' . esc_textarea( Data::shipping_setting( 'instructions' ) ) . '</textarea></td></tr>';
		echo '</table>';

		// Tariffe.
		echo '<h2>' . esc_html__( 'Tariffe per prodotto', 'ita-entries' ) . '</h2>';
		echo '<p>' . esc_html__( 'In euro, IVA esclusa, secondo la fascia di fatturato dell\'azienda.', 'ita-entries' ) . '</p><table class="form-table" role="presentation">';
		foreach ( (array) ( $pricing['tariffs_cents'] ?? array() ) as $bracket => $cents ) {
			echo '<tr><th scope="row"><label for="ita-tariff-' . esc_attr( $bracket ) . '">' . esc_html( Messages::bracket_label( (string) $bracket ) ) . '</label></th><td>';
			echo '€ <input type="number" min="0" step="0.01" name="tariffs[' . esc_attr( $bracket ) . ']" id="ita-tariff-' . esc_attr( $bracket ) . '" value="' . esc_attr( self::euro( (int) $cents ) ) . '" class="small-text" style="width:7em"></td></tr>';
		}
		echo '</table>';

		// Sconti.
		echo '<h2>' . esc_html__( 'Sconti quantità', 'ita-entries' ) . '</h2>';
		echo '<p>' . esc_html__( 'Lo sconto si applica a tutti i prodotti a pagamento quando l\'azienda raggiunge il numero indicato di prodotti a pagamento (il prodotto gratuito non conta, regolamento artt. 10 e 12). Le soglie vanno in ordine crescente; lascia vuote le righe che non servono.', 'ita-entries' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:420px"><thead><tr><th>' . esc_html__( 'Da quanti prodotti', 'ita-entries' ) . '</th><th>' . esc_html__( 'Sconto %', 'ita-entries' ) . '</th></tr></thead><tbody>';
		for ( $i = 0; $i < 5; $i++ ) {
			$row = $discounts[ $i ] ?? array();
			echo '<tr><td><input type="number" min="2" step="1" name="discounts[' . (int) $i . '][min]" value="' . esc_attr( isset( $row['min_products'] ) ? (string) $row['min_products'] : '' ) . '" class="small-text" aria-label="' . esc_attr__( 'Da quanti prodotti', 'ita-entries' ) . '"></td>';
			echo '<td><input type="number" min="0" max="100" step="1" name="discounts[' . (int) $i . '][percent]" value="' . esc_attr( isset( $row['percent'] ) ? (string) $row['percent'] : '' ) . '" class="small-text" aria-label="' . esc_attr__( 'Sconto %', 'ita-entries' ) . '"></td></tr>';
		}
		echo '</tbody></table>';

		// Paesi.
		echo '<h2>' . esc_html__( 'Paesi e ammissibilità', 'ita-entries' ) . '</h2>';
		echo '<p>' . esc_html__( 'Regolamento art. 4. Valgono per i prodotti delle categorie con vincoli (il tipo di vincolo si sceglie su ogni categoria) e, per i Paesi bloccati, per tutti i prodotti. Un prodotto con vincolo fatto in un Paese che non è nell\'UE né equiparato partecipa solo se è già in vendita nell\'UE e il campione parte dall\'UE.', 'ita-entries' ) . '</p><table class="form-table" role="presentation">';
		$lists = array(
			'eu'           => array( __( 'Paesi dell\'Unione europea', 'ita-entries' ), Countries::eu(), __( 'Da qui la spedizione diretta è sempre ammessa.', 'ita-entries' ) ),
			'direct_animal' => array( __( 'Paesi equiparati all\'UE per i prodotti di origine animale', 'ita-entries' ), Countries::direct_animal(), __( 'Extra-UE con le stesse regole sanitarie UE per carne, latticini, pesce, uova, miele: i prodotti con vincolo animale partecipano senza condizioni.', 'ita-entries' ) ),
			'direct_plant'  => array( __( 'Paesi equiparati all\'UE per i vegetali', 'ita-entries' ), Countries::direct_plant(), __( 'Extra-UE con le stesse regole fitosanitarie UE (Norvegia e Islanda no): i prodotti con vincolo vegetale partecipano senza condizioni.', 'ita-entries' ) ),
			'blocked'      => array( __( 'Paesi bloccati', 'ita-entries' ), Countries::blocked(), __( 'Qualsiasi prodotto partecipa solo se già importato nell\'UE e spedito dall\'UE.', 'ita-entries' ) ),
		);
		foreach ( $lists as $key => $list ) {
			echo '<tr><th scope="row">' . esc_html( $list[0] ) . '</th><td>' . self::countries_select( 'countries[' . $key . ']', $list[1], $countries ); // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
			echo '<p class="description">' . esc_html( $list[2] ) . '</p></td></tr>';
		}
		echo '</table>';

		Guard::settings_rows();

		submit_button( __( 'Salva impostazioni', 'ita-entries' ) );
		echo '</form>';

		Rules::settings_section();

		// Importazione dell'elenco categorie.
		$report = get_transient( 'ita_import_report_' . $uid );
		delete_transient( 'ita_import_report_' . $uid );
		echo '<hr><h2 id="ita-import">' . esc_html__( 'Importa elenco categorie', 'ita-entries' ) . '</h2>';
		if ( is_array( $report ) ) {
			/* translators: 1: categorie create, 2: categorie aggiornate */
			echo '<div class="notice notice-' . ( $report['errors'] ? 'warning' : 'success' ) . '"><p>' . esc_html( sprintf( __( 'Importazione fatta: %1$d voci create, %2$d già presenti e aggiornate.', 'ita-entries' ), $report['created'], $report['updated'] ) ) . '</p>';
			foreach ( $report['errors'] as $error ) {
				echo '<p>' . esc_html( (string) $error ) . '</p>';
			}
			if ( $report['extra'] ) {
				echo '<p>' . esc_html__( 'Voci presenti nel sito ma non nell\'elenco (non cancellate: decidi tu da ITA Iscrizioni → Categorie):', 'ita-entries' ) . ' ' . esc_html( implode( ', ', $report['extra'] ) ) . '</p>';
			}
			echo '</div>';
		}
		echo '<p>' . esc_html__( 'Incolla l\'elenco: una riga "1. Categoria" e sotto una riga per ogni sottocategoria che inizia con "•" o "-". In fondo alla riga puoi indicare il vincolo di provenienza: [animale], [vegetale], [verifica-animale] o [verifica-vegetale] (su una categoria vale per tutte le sue sottocategorie). Senza indicazione: nessun vincolo. Le voci che esistono già si aggiornano (ordine e vincoli); quelle nuove si creano; non si cancella niente.', 'ita-entries' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ita_import_categories">';
		wp_nonce_field( 'ita_import_categories', 'ita_import_nonce' );
		echo '<p><label><input type="checkbox" name="use_bundled" value="1"> ' . esc_html__( 'Usa l\'elenco 2028 allegato al plugin (invece del testo qui sotto)', 'ita-entries' ) . '</label></p>';
		echo '<textarea name="list" rows="12" class="large-text code" aria-label="' . esc_attr__( 'Elenco categorie', 'ita-entries' ) . '"></textarea>';
		submit_button( __( 'Importa categorie', 'ita-entries' ), 'secondary' );
		echo '</form></div>';
	}

	public static function import_categories(): void {
		$nonce = isset( $_POST['ita_import_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_import_nonce'] ) ) : '';
		if ( ! self::can_manage() || ! wp_verify_nonce( $nonce, 'ita_import_categories' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$text = ! empty( $_POST['use_bundled'] )
			? (string) file_get_contents( ITA_ENTRIES_DIR . 'data/categorie-2028.txt' )
			: ( isset( $_POST['list'] ) ? sanitize_textarea_field( wp_unslash( $_POST['list'] ) ) : '' );
		$report = Data::import_categories( $text );
		set_transient( 'ita_import_report_' . get_current_user_id(), $report, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-settings' ), admin_url( 'edit.php' ) ) . '#ita-import' );
		exit;
	}

	public static function save_settings(): void {
		$nonce = isset( $_POST['ita_settings_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_settings_nonce'] ) ) : '';
		if ( ! self::can_manage() || ! wp_verify_nonce( $nonce, 'ita_save_settings' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$post   = wp_unslash( $_POST );
		$errors = array();

		// Anno.
		$year = isset( $post['edition_year'] ) ? absint( $post['edition_year'] ) : 0;
		if ( $year >= 2028 && $year <= 2100 ) {
			update_option( 'ita_entries_edition_year', $year );
		} else {
			$errors[] = __( 'Anno dell\'edizione non valido.', 'ita-entries' );
		}

		// Date: formato e ordine (gratuità, poi campione gratuito, poi chiusura).
		$dates = array();
		foreach ( array_keys( Data::DATE_DEFAULTS ) as $key ) {
			$value = isset( $post['dates'][ $key ] ) ? sanitize_text_field( (string) $post['dates'][ $key ] ) : '';
			$check = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			if ( ! $check || $check->format( 'Y-m-d' ) !== $value ) {
				$errors[] = __( 'Una delle date non è valida.', 'ita-entries' );
				$dates    = array();
				break;
			}
			$dates[ $key ] = $value;
		}
		if ( $dates ) {
			if ( $dates['free_deadline'] > $dates['free_sample_deadline'] || $dates['free_sample_deadline'] > $dates['final_sample_deadline'] ) {
				$errors[] = __( 'Le date vanno in ordine: conferma del gratuito, poi campione del gratuito, poi chiusura.', 'ita-entries' );
			} elseif ( $dates['windows_start'] > $dates['final_sample_deadline'] || $dates['cold_block_start'] > $dates['cold_block_end'] || $dates['freezer_block_start'] > $dates['freezer_block_end'] ) {
				$errors[] = __( 'Controlla le date: la prima finestra deve venire prima della chiusura, e ogni periodo senza refrigerati o congelati deve iniziare prima di finire.', 'ita-entries' );
			} else {
				update_option( 'ita_entries_dates', $dates );
			}
		}

		// Spedizione: testo libero, a capo mantenuti.
		$shipping = array();
		foreach ( array( 'address', 'instructions' ) as $key ) {
			$shipping[ $key ] = isset( $post['shipping'][ $key ] ) ? sanitize_textarea_field( (string) $post['shipping'][ $key ] ) : '';
		}
		update_option( 'ita_entries_shipping', $shipping, false );

		// Tariffe e sconti: si salvano solo se il motore dei prezzi li accetta.
		$current = Data::pricing_config();
		$tariffs = array();
		foreach ( array_keys( (array) ( $current['tariffs_cents'] ?? array() ) ) as $bracket ) {
			$raw                = isset( $post['tariffs'][ $bracket ] ) ? str_replace( ',', '.', (string) $post['tariffs'][ $bracket ] ) : '';
			$tariffs[ $bracket ] = is_numeric( $raw ) ? (int) round( (float) $raw * 100 ) : -1;
		}
		$discounts = array();
		foreach ( (array) ( $post['discounts'] ?? array() ) as $row ) {
			$min = isset( $row['min'] ) ? trim( (string) $row['min'] ) : '';
			$pct = isset( $row['percent'] ) ? trim( (string) $row['percent'] ) : '';
			if ( '' === $min && '' === $pct ) {
				continue;
			}
			$discounts[] = array( 'min_products' => (int) $min, 'percent' => (int) $pct );
		}
		$config = array( 'tariffs_cents' => $tariffs, 'discounts' => $discounts );
		try {
			new Pricing( $config );
			update_option( 'ita_entries_pricing', $config );
		} catch ( \InvalidArgumentException $e ) {
			$errors[] = __( 'Tariffe o sconti non validi: le tariffe devono essere importi positivi, le soglie crescenti e le percentuali tra 0 e 100.', 'ita-entries' );
		}

		// Paesi.
		$valid = array_keys( Data::product_countries() );
		$lists = array();
		foreach ( array( 'eu', 'direct_animal', 'direct_plant', 'blocked' ) as $key ) {
			$codes         = isset( $post['countries'][ $key ] ) && is_array( $post['countries'][ $key ] ) ? $post['countries'][ $key ] : array();
			$lists[ $key ] = array_values( array_intersect( array_map( 'strval', $codes ), $valid ) );
		}
		if ( ! $lists['eu'] ) {
			$errors[] = __( 'L\'elenco dei Paesi UE non può essere vuoto.', 'ita-entries' );
		} else {
			update_option( Countries::OPTION, $lists );
		}

		Guard::save_settings( is_array( $post ) ? $post : array() );

		if ( $errors ) {
			set_transient( 'ita_settings_errors_' . get_current_user_id(), $errors, 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-settings', 'updated' => 1 ), admin_url( 'edit.php' ) ) );
		exit;
	}
}
