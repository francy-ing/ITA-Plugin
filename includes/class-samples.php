<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Arrivo dei campioni (capitolo 5.5): registro di ogni campione ricevuto, idoneo o no (reinvii illimitati),
 * stato del prodotto aggiornato, email all'azienda, gratuità che scade se il campione del prodotto gratuito
 * non arriva entro la data impostata.
 */
final class Samples {

	public const REASONS = array( 'lost', 'damaged', 'altered', 'non_conforming', 'other' );

	/** Stati in cui un campione può arrivare. */
	private const RECEIVABLE = array( 'confirmed', 'window_assigned', 'sample_invalid', 'free_expired', 'sample_arrived' );

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_post_ita_register_arrival', array( self::class, 'handle_page' ) );
		add_action( 'wp_ajax_ita_arrival_lookup', array( self::class, 'ajax_lookup' ) );
		add_action( 'add_meta_boxes_' . Data::CPT, array( self::class, 'meta_box' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'ita_entries_daily', array( self::class, 'expire_free' ) );
	}

	public static function reason_label( string $code ): string {
		$labels = array(
			'lost'           => __( 'Smarrito', 'ita-entries' ),
			'damaged'        => __( 'Danneggiato', 'ita-entries' ),
			'altered'        => __( 'Alterato (temperatura, confezione aperta)', 'ita-entries' ),
			'non_conforming' => __( 'Non conforme (quantità, etichetta, prodotto diverso)', 'ita-entries' ),
			'other'          => __( 'Altro', 'ita-entries' ),
		);
		return $labels[ $code ] ?? $code;
	}

	/** "Idoneo", "Arrivato, da controllare" oppure "Non idoneo – motivo". */
	public static function outcome_label( array $sample, bool $with_reason = true ): string {
		$outcome = (string) ( $sample['outcome'] ?? '' );
		if ( 'ok' === $outcome ) {
			return __( 'Idoneo', 'ita-entries' );
		}
		if ( 'pending' === $outcome ) {
			return __( 'Arrivato, da controllare', 'ita-entries' );
		}
		return __( 'Non idoneo', 'ita-entries' ) . ( $with_reason ? ' – ' . self::reason_label( (string) ( $sample['reason'] ?? '' ) ) : '' );
	}

	/** @return list<array<string,mixed>> campioni registrati, dal primo */
	public static function samples( int $entry_id ): array {
		return array_values( array_filter( get_post_meta( $entry_id, 'ita_sample', false ), 'is_array' ) );
	}

	public static function has_valid_sample( int $entry_id ): bool {
		foreach ( self::samples( $entry_id ) as $s ) {
			if ( 'ok' === ( $s['outcome'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	public static function find_by_code( string $code ): int {
		$code = strtoupper( trim( $code ) );
		if ( '' === $code ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => 'ita_code', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $code, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Registra un campione e aggiorna lo stato.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function record( int $entry_id, string $date, string $outcome, string $reason, string $note ): array {
		$status = Data::status( $entry_id );
		if ( ! in_array( $status, self::RECEIVABLE, true ) ) {
			/* translators: %s: stato del prodotto */
			return array( 'ok' => false, 'message' => sprintf( __( 'Prodotto nello stato "%s": il campione non si può registrare. Controlla il prodotto.', 'ita-entries' ), Messages::status_label( $status ) ) );
		}
		$outcome = in_array( $outcome, array( 'invalid', 'pending' ), true ) ? $outcome : 'ok';
		$reason  = 'invalid' === $outcome && in_array( $reason, self::REASONS, true ) ? $reason : '';
		$author  = (int) get_post_field( 'post_author', $entry_id );
		$label   = (string) get_post_meta( $entry_id, 'ita_code', true ) . ' – ' . get_the_title( $entry_id ) . ' (' . (string) get_user_meta( $author, 'ita_company_name', true ) . '): ';

		// Campione arrivato ma ancora da controllare: si completa la stessa registrazione, non se ne crea un'altra.
		$pending = null;
		foreach ( get_post_meta( $entry_id, 'ita_sample', false ) as $row ) {
			if ( is_array( $row ) && 'pending' === ( $row['outcome'] ?? '' ) ) {
				$pending = $row;
			}
		}
		if ( 'pending' === $outcome ) {
			if ( $pending ) {
				return array( 'ok' => false, 'message' => $label . __( 'c\'è già un campione arrivato e da controllare: registra l\'esito (idoneo o non idoneo).', 'ita-entries' ) );
			}
			add_post_meta( $entry_id, 'ita_sample', array( 'date' => $date, 'outcome' => 'pending', 'reason' => '', 'note' => $note, 'by' => get_current_user_id(), 'logged_at' => gmdate( 'c' ) ) );
			Data::set_status( $entry_id, 'sample_arrived', 'campione arrivato il ' . $date . ', da controllare' );
			return array( 'ok' => true, 'message' => $label . __( 'arrivato, da controllare. Quando lo apri, registra di nuovo il codice con l\'esito.', 'ita-entries' ) );
		}
		if ( $pending ) {
			$checked              = $pending;
			$checked['outcome']   = $outcome;
			$checked['reason']    = $reason;
			$checked['note']      = trim( (string) ( $pending['note'] ?? '' ) . ( '' !== $note ? ' ' . $note : '' ) );
			$checked['checked_at'] = gmdate( 'c' );
			$checked['checked_by'] = get_current_user_id();
			update_post_meta( $entry_id, 'ita_sample', $checked, $pending );
			$date   = (string) $pending['date']; // per scadenze e gratuità conta il giorno di arrivo
			$status = 'window_assigned';         // stato di partenza ai fini delle regole qui sotto
		} else {
			add_post_meta(
				$entry_id,
				'ita_sample',
				array(
					'date'      => $date,
					'outcome'   => $outcome,
					'reason'    => $reason,
					'note'      => $note,
					'by'        => get_current_user_id(),
					'logged_at' => gmdate( 'c' ),
				)
			);
		}

		$warnings = array();
		if ( $date > Data::date_setting( 'final_sample_deadline' ) ) {
			$warnings[] = __( 'Attenzione: arrivato dopo la chiusura.', 'ita-entries' );
		}

		if ( 'invalid' === $outcome ) {
			Data::set_status( $entry_id, 'sample_invalid', 'campione non idoneo: ' . $reason );
			Mailer::send_sample_invalid( $author, $entry_id, $reason, $note );
			$text = __( 'registrato come NON idoneo; l\'azienda è stata avvisata. Assegna una nuova finestra per il reinvio.', 'ita-entries' );
		} elseif ( get_post_meta( $entry_id, 'ita_free', true ) && $date > Data::date_setting( 'free_sample_deadline' ) ) {
			// Prodotto gratuito arrivato dopo la data: il campione resta registrato, ma la gratuità decade.
			self::expire( $entry_id, 'campione gratuito arrivato il ' . $date );
			$text = __( 'registrato come idoneo, ma è il prodotto gratuito arrivato dopo la scadenza: gratuità scaduta, l\'azienda può pagare la quota o rinunciare.', 'ita-entries' );
		} elseif ( 'free_expired' === $status ) {
			$text = __( 'registrato come idoneo. Il prodotto resta in "Gratuità scaduta" finché l\'azienda non paga la quota.', 'ita-entries' );
		} else {
			Data::set_status( $entry_id, 'sample_received', 'campione idoneo del ' . $date );
			Mailer::send_sample_received( $author, $entry_id );
			$text = __( 'registrato come idoneo; l\'azienda è stata avvisata.', 'ita-entries' );
		}
		return array( 'ok' => true, 'message' => trim( $label . $text . ' ' . implode( ' ', $warnings ) ) );
	}

	// ---- Gratuità scaduta ----

	private static function expire( int $entry_id, string $note ): void {
		Data::set_status( $entry_id, 'free_expired', $note );
		Mailer::send_free_expired( (int) get_post_field( 'post_author', $entry_id ), $entry_id );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'ita_entries_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ita_entries_daily' );
		}
	}

	/** Ogni giorno, passata la data: prodotti gratuiti senza campione idoneo → "Gratuità scaduta". */
	public static function expire_free(): void {
		if ( new \DateTimeImmutable( 'now', wp_timezone() ) <= Data::free_sample_deadline() ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => 'ita_free', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( in_array( Data::status( $id ), array( 'confirmed', 'window_assigned', 'sample_invalid' ), true ) && ! self::has_valid_sample( $id ) ) {
				self::expire( $id, 'campione gratuito non arrivato entro la data' );
			}
		}
	}

	// ---- Pagina "Arrivi" ----

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Data::CPT, __( 'Arrivo campioni', 'ita-entries' ), __( 'Arrivi', 'ita-entries' ), Data::CAP, 'ita-arrivals', array( self::class, 'page' ) );
	}

	public static function page(): void {
		$uid        = get_current_user_id();
		$result     = get_transient( 'ita_arrival_result_' . $uid );
		$candidates = get_transient( 'ita_arrival_candidates_' . $uid );
		delete_transient( 'ita_arrival_result_' . $uid );
		delete_transient( 'ita_arrival_candidates_' . $uid );
		$last    = get_transient( 'ita_arrival_last_' . $uid );
		$date    = is_array( $last ) && ! empty( $last['date'] ) ? (string) $last['date'] : wp_date( 'Y-m-d' );
		// phpcs:disable WordPress.Security.NonceVerification -- solo lettura
		$prefill = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$f_date  = isset( $_GET['reg_date'] ) ? sanitize_text_field( wp_unslash( $_GET['reg_date'] ) ) : $date;
		$f_date  = '' === $f_date ? 'all' : $f_date; // data vuota = tutte le date
		$f_out   = isset( $_GET['reg_outcome'] ) ? sanitize_key( wp_unslash( $_GET['reg_outcome'] ) ) : '';
		// phpcs:enable

		echo '<div class="wrap"><h1>' . esc_html__( 'Arrivo campioni', 'ita-entries' ) . '</h1>';
		if ( is_array( $result ) ) {
			echo '<div class="notice ' . ( $result['ok'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( (string) $result['message'] ) . '</p></div>';
		}
		if ( is_array( $candidates ) ) {
			self::candidates_table( $candidates );
		}

		echo '<p>' . esc_html__( 'Scrivi (o leggi con il lettore) il codice di iscrizione scritto sul pacco: sotto il campo compare il prodotto corrispondente. Se il codice non c\'è o non corrisponde, compare l\'elenco dei campioni attesi da cui scegliere (puoi filtrarlo scrivendo il nome del prodotto o dell\'azienda).', 'ita-entries' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ita_register_arrival">';
		wp_nonce_field( 'ita_register_arrival', 'ita_arrival_nonce' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ita-arrival-code">' . esc_html__( 'Codice, prodotto o azienda', 'ita-entries' ) . '</label></th><td><input type="text" name="code" id="ita-arrival-code" class="regular-text" autofocus autocomplete="off" placeholder="ITA28-0001" value="' . esc_attr( $prefill ) . '" style="font-size:20px"><div id="ita-arrival-preview" aria-live="polite" style="margin-top:8px"></div></td></tr>';
		echo '<tr><th scope="row"><label for="ita-arrival-date">' . esc_html__( 'Data di arrivo', 'ita-entries' ) . '</label></th><td><input type="date" name="date" id="ita-arrival-date" value="' . esc_attr( $date ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Esito', 'ita-entries' ) . '</th><td><fieldset>'
			. '<label><input type="radio" name="outcome" value="ok" checked> ' . esc_html__( 'Idoneo: integro e conforme', 'ita-entries' ) . '</label><br>'
			. '<label><input type="radio" name="outcome" value="invalid"> ' . esc_html__( 'Non idoneo', 'ita-entries' ) . '</label><br>'
			. '<label><input type="radio" name="outcome" value="pending"> ' . esc_html__( 'Arrivato, da controllare (l\'esito si registra dopo, quando si apre il pacco)', 'ita-entries' ) . '</label></fieldset></td></tr>';
		echo '<tr><th scope="row"><label for="ita-arrival-reason">' . esc_html__( 'Motivo (se non idoneo)', 'ita-entries' ) . '</label></th><td><select name="reason" id="ita-arrival-reason"><option value="">—</option>';
		foreach ( self::REASONS as $r ) {
			echo '<option value="' . esc_attr( $r ) . '">' . esc_html( self::reason_label( $r ) ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="ita-arrival-note">' . esc_html__( 'Nota', 'ita-entries' ) . '</label></th><td><input type="text" name="note" id="ita-arrival-note" class="large-text"><p class="description">' . esc_html__( 'Facoltativa. Se il campione non è idoneo, la nota viene riportata nell\'email all\'azienda.', 'ita-entries' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Registra arrivo', 'ita-entries' ) );
		echo '</form>';

		self::register_table( $f_date, $f_out );
		echo self::lookup_script(); // phpcs:ignore WordPress.Security.EscapeOutput -- dati passati con wp_json_encode, testo inserito con textContent
		echo '</div>';
	}

	/** Stati di chi deve ancora mandare (o rimandare) il campione. */
	private const AWAITING = array( 'window_assigned', 'confirmed', 'sample_invalid', 'sample_arrived' );

	/** @return array<string,string> riga descrittiva di un prodotto per la pagina Arrivi */
	private static function describe( int $id ): array {
		$author = (int) get_post_field( 'post_author', $id );
		return array(
			'code'    => (string) get_post_meta( $id, 'ita_code', true ),
			'product' => get_the_title( $id ),
			'company' => (string) get_user_meta( $author, 'ita_company_name', true ),
			'window'  => Data::window_label( (string) get_post_meta( $id, 'ita_window', true ) ),
			'status'  => Messages::status_label( Data::status( $id ) ),
			'cold'    => Messages::refrigeration_label( (string) get_post_meta( $id, 'ita_refrigeration', true ) ),
			'ok'      => in_array( Data::status( $id ), self::RECEIVABLE, true ) ? '1' : '',
		);
	}

	/** Campioni attesi: prodotti con finestra assegnata, confermati o da reinviare, ordinati per settimana. */
	private static function awaiting(): array {
		$ids = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( array( 'key' => 'ita_status', 'value' => self::AWAITING, 'compare' => 'IN' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$rows = array_map( array( self::class, 'describe' ), array_map( 'intval', $ids ) );
		$keys = array_map( static fn( int $id ): string => (string) get_post_meta( $id, 'ita_window', true ) . '|' . get_post_meta( $id, 'ita_code', true ), array_map( 'intval', $ids ) );
		array_multisort( $keys, SORT_STRING, $rows );
		return $rows;
	}

	/** Mentre si scrive il codice: il prodotto corrispondente, oppure l'elenco dei campioni attesi. */
	public static function ajax_lookup(): void {
		if ( ! current_user_can( Data::CAP ) || ! check_ajax_referer( 'ita_arrival_lookup', 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$id   = self::find_by_code( $code );
		if ( $id ) {
			wp_send_json_success( array( 'match' => self::describe( $id ) ) );
		}
		wp_send_json_success( array( 'match' => null, 'awaiting' => self::awaiting() ) );
	}

	/** Script della pagina Arrivi: anteprima del prodotto e scelta dall'elenco dei campioni attesi. */
	private static function lookup_script(): string {
		$cfg = array(
			'url'     => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'ita_arrival_lookup' ),
			'found'   => __( 'Corrisponde a', 'ita-entries' ),
			'blocked' => __( 'Attenzione: in questo stato il campione non si può registrare.', 'ita-entries' ),
			'none'    => __( 'Nessun prodotto con questo codice. Campioni attesi (scegli quello del pacco, oppure scrivi un nome per filtrare):', 'ita-entries' ),
			'empty'   => __( 'Nessun campione atteso.', 'ita-entries' ),
			'pick'    => __( 'Seleziona', 'ita-entries' ),
			'heads'   => array( __( 'Codice', 'ita-entries' ), __( 'Prodotto', 'ita-entries' ), __( 'Azienda', 'ita-entries' ), __( 'Settimana', 'ita-entries' ), __( 'Stato', 'ita-entries' ), '' ),
		);
		return '<script>(function(){var c=' . wp_json_encode( $cfg ) . ';'
			. 'var input=document.getElementById("ita-arrival-code"),box=document.getElementById("ita-arrival-preview"),timer;'
			. 'if(!input||!box)return;'
			. 'function el(t,txt){var e=document.createElement(t);if(txt!==undefined)e.textContent=txt;return e;}'
			. 'function show(data){box.innerHTML="";var q=input.value.trim();if(!q){return;}'
			. 'if(data.match){var m=data.match,p=el("p");p.appendChild(el("strong",c.found+": "));p.appendChild(document.createTextNode(m.code+" – "+m.product+" – "+m.company+(m.window?" – "+m.window:"")+" – "+m.status+" – "+m.cold));box.appendChild(p);'
			. 'if(!m.ok){box.appendChild(el("p",c.blocked)).style.color="#b32d2e";}box.className="notice notice-info inline";return;}'
			. 'box.className="notice notice-warning inline";box.appendChild(el("p",c.none));var rows=data.awaiting||[],f=q.toLowerCase();'
			. 'if(!/^ita\d/i.test(q)){rows=rows.filter(function(r){return (r.product+" "+r.company+" "+r.code).toLowerCase().indexOf(f)!==-1;});}'
			. 'if(!rows.length){box.appendChild(el("p",c.empty));return;}'
			. 'var t=el("table"),h=el("tr");t.className="widefat striped";c.heads.forEach(function(x){h.appendChild(el("th",x));});var th=el("thead");th.appendChild(h);t.appendChild(th);var tb=el("tbody");'
			. 'rows.forEach(function(r){var tr=el("tr");[r.code,r.product,r.company,r.window,r.status].forEach(function(v){tr.appendChild(el("td",v||"–"));});'
			. 'var td=el("td"),b=el("button",c.pick);b.type="button";b.className="button";b.onclick=function(){input.value=r.code;lookup();input.focus();};td.appendChild(b);tr.appendChild(td);tb.appendChild(tr);});'
			. 't.appendChild(tb);box.appendChild(t);}'
			. 'function lookup(){var q=input.value.trim();if(!q){box.innerHTML="";box.className="";return;}'
			. 'fetch(c.url+"?action=ita_arrival_lookup&nonce="+encodeURIComponent(c.nonce)+"&code="+encodeURIComponent(q),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success)show(j.data);});}'
			. 'input.addEventListener("input",function(){clearTimeout(timer);timer=setTimeout(lookup,250);});if(input.value)lookup();'
			. '})();</script>';
	}

	/** Prodotti trovati con una ricerca per nome: si sceglie quello giusto, non si registra niente da soli. */
	private static function candidates_table( array $data ): void {
		$ids = array_map( 'intval', (array) ( $data['ids'] ?? array() ) );
		echo '<div class="notice notice-info"><p>';
		/* translators: %s: testo cercato */
		echo esc_html( sprintf( __( 'Nessun codice "%s": ecco i prodotti che corrispondono. Scegli quello del pacco.', 'ita-entries' ), (string) ( $data['query'] ?? '' ) ) );
		echo '</p>';
		if ( ! $ids ) {
			echo '<p>' . esc_html__( 'Nessun prodotto trovato.', 'ita-entries' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped" style="margin-bottom:12px"><thead><tr><th>' . esc_html__( 'Codice', 'ita-entries' ) . '</th><th>' . esc_html__( 'Prodotto', 'ita-entries' ) . '</th><th>' . esc_html__( 'Azienda', 'ita-entries' ) . '</th><th>' . esc_html__( 'Stato', 'ita-entries' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $ids as $id ) {
			$code   = (string) get_post_meta( $id, 'ita_code', true );
			$author = (int) get_post_field( 'post_author', $id );
			$status = Data::status( $id );
			$action = in_array( $status, self::RECEIVABLE, true ) && '' !== $code
				? '<a class="button" href="' . esc_url( add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-arrivals', 'code' => $code ), admin_url( 'edit.php' ) ) ) . '">' . esc_html__( 'Usa questo', 'ita-entries' ) . '</a>'
				: esc_html__( 'Non registrabile in questo stato', 'ita-entries' );
			echo '<tr><td>' . esc_html( '' !== $code ? $code : '–' ) . '</td><td>' . esc_html( get_the_title( $id ) ) . '</td><td>' . esc_html( (string) get_user_meta( $author, 'ita_company_name', true ) ) . '</td><td>' . esc_html( Messages::status_label( $status ) ) . '</td><td>' . $action . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $action escapato sopra
		}
		echo '</tbody></table></div>';
	}

	/** Prodotti il cui nome, brand o azienda contiene il testo cercato (massimo 20). */
	private static function search( string $query ): array {
		$ids = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => 20,
				'fields'      => 'ids',
				's'           => $query,
			)
		);
		$users = get_users(
			array(
				'role'       => Data::ROLE,
				'fields'     => 'ID',
				'number'     => 20,
				'meta_query' => array( array( 'key' => 'ita_company_name', 'value' => $query, 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $users ) {
			$ids = array_merge(
				$ids,
				get_posts( array( 'post_type' => Data::CPT, 'post_status' => 'any', 'numberposts' => 20, 'fields' => 'ids', 'author__in' => array_map( 'intval', $users ) ) )
			);
		}
		$brand = get_posts(
			array(
				'post_type'   => Data::CPT,
				'post_status' => 'any',
				'numberposts' => 20,
				'fields'      => 'ids',
				'meta_query'  => array( array( 'key' => 'ita_brand', 'value' => $query, 'compare' => 'LIKE' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return array_slice( array_values( array_unique( array_map( 'intval', array_merge( $ids, $brand ) ) ) ), 0, 20 );
	}

	/** Registro degli arrivi: tutti i campioni, filtrabili per data ed esito, dal più recente. */
	private static function register_table( string $date, string $outcome ): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id DESC LIMIT 3000", 'ita_sample' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$list = array();
		foreach ( (array) $rows as $row ) {
			$s = maybe_unserialize( $row['meta_value'] );
			if ( ! is_array( $s ) ) {
				continue;
			}
			if ( 'all' !== $date && ( $s['date'] ?? '' ) !== $date ) {
				continue;
			}
			if ( in_array( $outcome, array( 'ok', 'invalid', 'pending' ), true ) && ( $s['outcome'] ?? '' ) !== $outcome ) {
				continue;
			}
			$s['id'] = (int) $row['post_id'];
			$list[]  = $s;
		}
		usort(
			$list,
			static function ( array $a, array $b ): int {
				return array( (string) ( $b['date'] ?? '' ), (string) ( $b['logged_at'] ?? '' ) ) <=> array( (string) ( $a['date'] ?? '' ), (string) ( $a['logged_at'] ?? '' ) );
			}
		);

		echo '<h2>' . esc_html__( 'Registro degli arrivi', 'ita-entries' ) . '</h2>';
		echo '<form method="get" style="margin-bottom:12px"><input type="hidden" name="post_type" value="' . esc_attr( Data::CPT ) . '"><input type="hidden" name="page" value="ita-arrivals">';
		echo '<label>' . esc_html__( 'Data', 'ita-entries' ) . ' <input type="date" name="reg_date" value="' . esc_attr( 'all' === $date ? '' : $date ) . '"></label> ';
		echo '<label><input type="checkbox" name="reg_date" value="all"' . checked( 'all', $date, false ) . '> ' . esc_html__( 'tutte le date', 'ita-entries' ) . '</label> ';
		echo '<select name="reg_outcome" aria-label="' . esc_attr__( 'Esito', 'ita-entries' ) . '"><option value="">' . esc_html__( 'Tutti gli esiti', 'ita-entries' ) . '</option><option value="ok"' . selected( $outcome, 'ok', false ) . '>' . esc_html__( 'Idonei', 'ita-entries' ) . '</option><option value="invalid"' . selected( $outcome, 'invalid', false ) . '>' . esc_html__( 'Non idonei', 'ita-entries' ) . '</option><option value="pending"' . selected( $outcome, 'pending', false ) . '>' . esc_html__( 'Da controllare', 'ita-entries' ) . '</option></select> ';
		echo '<button class="button">' . esc_html__( 'Filtra', 'ita-entries' ) . '</button></form>';
		if ( ! $list ) {
			echo '<p>' . esc_html__( 'Nessun campione registrato con questi filtri.', 'ita-entries' ) . '</p>';
			return;
		}
		/* translators: %d: numero di campioni */
		echo '<p>' . esc_html( sprintf( _n( '%d campione.', '%d campioni.', count( $list ), 'ita-entries' ), count( $list ) ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Data', 'ita-entries' ), __( 'Codice', 'ita-entries' ), __( 'Prodotto', 'ita-entries' ), __( 'Azienda', 'ita-entries' ), __( 'Esito', 'ita-entries' ), __( 'Motivo', 'ita-entries' ), __( 'Nota', 'ita-entries' ), __( 'Registrato da', 'ita-entries' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $list as $s ) {
			$author = (int) get_post_field( 'post_author', $s['id'] );
			$user   = ! empty( $s['by'] ) ? get_userdata( (int) $s['by'] ) : false;
			echo '<tr><td>' . esc_html( wp_date( 'd/m/Y', (int) strtotime( (string) ( $s['date'] ?? '' ) . ' 12:00:00' ) ) ) . '</td>'
				. '<td>' . esc_html( (string) get_post_meta( $s['id'], 'ita_code', true ) ) . '</td>'
				. '<td><a href="' . esc_url( (string) get_edit_post_link( $s['id'] ) ) . '">' . esc_html( get_the_title( $s['id'] ) ) . '</a></td>'
				. '<td>' . esc_html( (string) get_user_meta( $author, 'ita_company_name', true ) ) . '</td>'
				. '<td>' . esc_html( self::outcome_label( $s, false ) ) . '</td>'
				. '<td>' . esc_html( 'invalid' === ( $s['outcome'] ?? '' ) ? self::reason_label( (string) ( $s['reason'] ?? '' ) ) : '' ) . '</td>'
				. '<td>' . esc_html( (string) ( $s['note'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( $user ? $user->display_name : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function handle_page(): void {
		$nonce = isset( $_POST['ita_arrival_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ita_arrival_nonce'] ) ) : '';
		if ( ! current_user_can( Data::CAP ) || ! wp_verify_nonce( $nonce, 'ita_register_arrival' ) ) {
			wp_die( esc_html( Messages::error( 'nonce' ) ), '', array( 'response' => 403 ) );
		}
		$code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$date    = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$outcome = isset( $_POST['outcome'] ) ? sanitize_key( wp_unslash( $_POST['outcome'] ) ) : 'ok';
		$reason  = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$note    = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$valid   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$uid     = get_current_user_id();
		$result  = null;

		if ( '' === trim( $code ) ) {
			$result = array( 'ok' => false, 'message' => __( 'Scrivi un codice, un prodotto o un\'azienda.', 'ita-entries' ) );
		} elseif ( ! $valid || $valid->format( 'Y-m-d' ) !== $date ) {
			$result = array( 'ok' => false, 'message' => __( 'Data non valida.', 'ita-entries' ) );
		} elseif ( 'invalid' === $outcome && '' === $reason ) {
			$result = array( 'ok' => false, 'message' => __( 'Per un campione non idoneo scegli il motivo.', 'ita-entries' ) );
		} else {
			$id = self::find_by_code( $code );
			if ( $id ) {
				$result = self::record( $id, $date, $outcome, $reason, $note );
			} else {
				// Nessun codice esatto: si cerca per nome e si fa scegliere, senza registrare.
				set_transient( 'ita_arrival_candidates_' . $uid, array( 'query' => $code, 'ids' => self::search( $code ) ), 5 * MINUTE_IN_SECONDS );
			}
		}
		if ( $result ) {
			set_transient( 'ita_arrival_result_' . $uid, $result, 5 * MINUTE_IN_SECONDS );
		}
		set_transient( 'ita_arrival_last_' . $uid, array( 'date' => $valid ? $date : '' ), DAY_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'post_type' => Data::CPT, 'page' => 'ita-arrivals' ), admin_url( 'edit.php' ) ) );
		exit;
	}

	/** Ultimo campione in breve, per l'elenco prodotti: "Idoneo, 14/11" oppure "Non idoneo (Danneggiato), 14/11". */
	public static function last_summary( int $entry_id ): string {
		$samples = self::samples( $entry_id );
		if ( ! $samples ) {
			return '';
		}
		$last = end( $samples );
		$when = wp_date( 'd/m', (int) strtotime( (string) ( $last['date'] ?? '' ) . ' 12:00:00' ) );
		$text = self::outcome_label( $last );
		$more = count( $samples ) > 1 ? ' · ' . sprintf( /* translators: %d: numero di campioni */ __( '%d campioni', 'ita-entries' ), count( $samples ) ) : '';
		return $text . ', ' . $when . $more;
	}

	// ---- Scheda del prodotto: campioni ricevuti ----

	public static function meta_box(): void {
		add_meta_box( 'ita_samples_box', __( 'Campioni ricevuti', 'ita-entries' ), array( self::class, 'render_box' ), Data::CPT, 'normal', 'default' );
	}

	public static function render_box( \WP_Post $post ): void {
		$samples = self::samples( $post->ID );
		if ( ! $samples ) {
			echo '<p>' . esc_html__( 'Nessun campione registrato. Gli arrivi si registrano da ITA Iscrizioni → Arrivi.', 'ita-entries' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Data', 'ita-entries' ) . '</th><th>' . esc_html__( 'Esito', 'ita-entries' ) . '</th><th>' . esc_html__( 'Nota', 'ita-entries' ) . '</th><th>' . esc_html__( 'Registrato da', 'ita-entries' ) . '</th></tr></thead><tbody>';
		foreach ( $samples as $s ) {
			$user  = ! empty( $s['by'] ) ? get_userdata( (int) $s['by'] ) : false;
			$esito = self::outcome_label( $s );
			echo '<tr><td>' . esc_html( Data::date_words( (int) strtotime( (string) ( $s['date'] ?? '' ) . ' 12:00:00' ) ) ) . '</td><td>' . esc_html( $esito ) . '</td><td>' . esc_html( (string) ( $s['note'] ?? '' ) ) . '</td><td>' . esc_html( $user ? $user->display_name : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
