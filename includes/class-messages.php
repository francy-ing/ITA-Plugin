<?php
declare(strict_types=1);

namespace ITA_Entries;

/** Tutti i testi visibili passano da qui, così WPML può tradurli dal dominio "ita-entries". */
final class Messages {

	public static function error( string $code ): string {
		switch ( $code ) {
			case 'required':
				return __( 'Campo obbligatorio.', 'ita-entries' );
			case 'too_long':
				return __( 'Testo troppo lungo.', 'ita-entries' );
			case 'invalid_email':
				return __( 'Indirizzo email non valido.', 'ita-entries' );
			case 'invalid_phone':
				return __( 'Numero di telefono non valido.', 'ita-entries' );
			case 'invalid_vat':
				return __( 'Partita IVA o VAT number non valido.', 'ita-entries' );
			case 'invalid_zip':
				return __( 'Il codice postale non è valido per il Paese selezionato.', 'ita-entries' );
			case 'invalid_sdi':
				return __( 'Il codice destinatario ha 7 caratteri tra lettere e numeri.', 'ita-entries' );
			case 'invalid_choice':
				return __( 'Scelta non valida.', 'ita-entries' );
			case 'invalid_number':
				return __( 'Numero non valido.', 'ita-entries' );
			case 'pec_or_sdi':
				return __( 'Per le aziende italiane serve la PEC oppure il codice destinatario.', 'ita-entries' );
			case 'password_short':
				return __( 'La password deve avere almeno 12 caratteri.', 'ita-entries' );
			case 'password_spaces':
				return __( 'La password non può contenere spazi.', 'ita-entries' );
			case 'password_weak':
				return __( 'Password troppo semplice: usa più caratteri diversi.', 'ita-entries' );
			case 'password_email':
				return __( 'La password non deve contenere il tuo indirizzo email.', 'ita-entries' );
			case 'password_mismatch':
				return __( 'Le due password non coincidono.', 'ita-entries' );
			case 'password_reenter':
				return __( 'Per sicurezza la password non viene conservata: reinseriscila nei due campi.', 'ita-entries' );
			case 'consent_required':
				return __( 'Questa accettazione è obbligatoria.', 'ita-entries' );
			case 'vat_taken':
				return __( 'Questa Partita IVA ha già un account. Per assistenza scrivi a ITA.', 'ita-entries' );
			case 'email_taken':
				return __( 'Questo indirizzo email è già registrato.', 'ita-entries' );
			case 'photo_too_large':
				return __( 'La foto supera i 5 MB.', 'ita-entries' );
			case 'photo_type':
				return __( 'La foto deve essere in formato JPG, PNG o WebP.', 'ita-entries' );
			case 'photo_upload':
				return __( 'Non è stato possibile caricare la foto. Riprova.', 'ita-entries' );
			case 'nonce':
				return __( 'La sessione è scaduta. Ricarica la pagina e riprova.', 'ita-entries' );
			case 'too_many':
				return __( 'Troppi tentativi da questa connessione. Riprova tra un\'ora oppure scrivi a info@itasteawards.com.', 'ita-entries' );
			case 'bot_check':
				return __( 'Il controllo di sicurezza non è riuscito. Attendi che compaia la spunta sopra il pulsante e riprova; se il problema continua, scrivi a info@itasteawards.com.', 'ita-entries' );
			case 'account_failed':
				return __( 'Non è stato possibile creare l\'account. Riprova o contatta ITA.', 'ita-entries' );
			case 'eu_import_required':
				return __( 'Il prodotto può partecipare solo se è già stato regolarmente importato nell\'UE tramite un operatore stabilito nell\'UE.', 'ita-entries' );
			case 'eu_shipping_required':
				return __( 'Il prodotto può partecipare solo se il campione viene spedito dall\'interno dell\'UE.', 'ita-entries' );
		}
		return __( 'Valore non valido.', 'ita-entries' );
	}

	/** Avvisi dopo una conferma o un annullamento. */
	public static function notice( string $code ): string {
		switch ( $code ) {
			case 'confirmed':
				return __( 'Prodotti confermati. Non c\'era nulla da pagare.', 'ita-entries' );
			case 'cancelled':
				return __( 'Ordine annullato: i prodotti sono tornati in bozza.', 'ita-entries' );
			case 'open_order':
				return __( 'Hai già un pagamento in corso: completalo prima di confermare altri prodotti.', 'ita-entries' );
			case 'not_confirmable':
				return __( 'Seleziona almeno un prodotto in bozza con la scheda completa.', 'ita-entries' );
			case 'pricing_error':
				return __( 'Non è stato possibile calcolare l\'importo: manca la fascia di fatturato. Scrivi a ITA.', 'ita-entries' );
			case 'registered':
				return __( 'Registrazione completata, grazie! Ti abbiamo inviato un\'email per confermare l\'indirizzo: controlla anche la posta indesiderata. Intanto puoi già inserire i tuoi prodotti.', 'ita-entries' );
			case 'verified':
				return __( 'Indirizzo email confermato, grazie. Ora puoi confermare i tuoi prodotti.', 'ita-entries' );
			case 'verify_already':
				return __( 'Il tuo indirizzo email è già confermato.', 'ita-entries' );
			case 'verify_invalid':
				return __( 'Il link non è valido o è scaduto. Accedi all\'area riservata e chiedi una nuova email di conferma.', 'ita-entries' );
			case 'verify_resent':
				return __( 'Ti abbiamo inviato di nuovo l\'email di conferma. Controlla anche nella posta indesiderata.', 'ita-entries' );
			case 'renounced':
				return __( 'Hai rinunciato al prodotto: non parteciperà alla valutazione.', 'ita-entries' );
			case 'expired_paid':
				return __( 'Con lo sconto sul totale dei prodotti non c\'era nulla da pagare: il prodotto resta in valutazione.', 'ita-entries' );
			case 'rules_accepted':
				return __( 'Grazie: la tua accettazione del regolamento è stata registrata.', 'ita-entries' );
			case 'rules_needed':
				return __( 'Prima di confermare i prodotti accetta la nuova versione del regolamento.', 'ita-entries' );
			case 'email_unverified':
				return __( 'Prima di confermare i prodotti conferma il tuo indirizzo email.', 'ita-entries' );
			case 'order_failed':
				return __( 'Non è stato possibile creare l\'ordine di pagamento. Riprova o scrivi a ITA.', 'ita-entries' );
		}
		return '';
	}

	/** Importo in euro da centesimi, con i separatori della lingua di chi naviga. */
	public static function money( int $cents ): string {
		return '€ ' . number_format_i18n( $cents / 100, 2 );
	}

	public static function field_label( string $field ): string {
		$labels = array(
			'company_name'        => __( 'Ragione sociale', 'ita-entries' ),
			'vat'                 => __( 'Partita IVA / VAT number', 'ita-entries' ),
			'country'             => __( 'Paese della sede', 'ita-entries' ),
			'address'             => __( 'Indirizzo della sede', 'ita-entries' ),
			'city'                => __( 'Città', 'ita-entries' ),
			'state'               => __( 'Provincia / Stato / Regione', 'ita-entries' ),
			'zip'                 => __( 'CAP / codice postale', 'ita-entries' ),
			'billing_state'       => __( 'Provincia / Stato / Regione (fatturazione)', 'ita-entries' ),
			'revenue_bracket'     => __( 'Fatturato annuo dell\'ultimo esercizio chiuso', 'ita-entries' ),
			'billing_address'     => __( 'Indirizzo di fatturazione', 'ita-entries' ),
			'billing_city'        => __( 'Città di fatturazione', 'ita-entries' ),
			'billing_zip'         => __( 'CAP di fatturazione', 'ita-entries' ),
			'pec'                 => __( 'PEC', 'ita-entries' ),
			'sdi_code'            => __( 'Codice destinatario', 'ita-entries' ),
			'referent_name'       => __( 'Nome e cognome del referente', 'ita-entries' ),
			'referent_email'      => __( 'Email del referente', 'ita-entries' ),
			'referent_phone'      => __( 'Telefono del referente', 'ita-entries' ),
			'language'            => __( 'Lingua preferita', 'ita-entries' ),
			'password'            => __( 'Password', 'ita-entries' ),
			'password_confirm'    => __( 'Conferma password', 'ita-entries' ),
			'consent_rules'       => __( 'Accettazione del regolamento', 'ita-entries' ),
			'consent_clauses'     => __( 'Approvazione delle clausole (artt. 1341-1342 c.c.)', 'ita-entries' ),
			'consent_privacy'     => __( 'Presa visione dell\'informativa privacy', 'ita-entries' ),
			'account_status'      => __( 'Stato dell\'account', 'ita-entries' ),
			'billing_same'        => __( 'Fatturazione all\'indirizzo della sede', 'ita-entries' ),
			'name'                => __( 'Nome del prodotto', 'ita-entries' ),
			'brand'               => __( 'Brand', 'ita-entries' ),
			'producer'            => __( 'Produttore / azienda', 'ita-entries' ),
			'subcategory_id'      => __( 'Categoria e sottocategoria', 'ita-entries' ),
			'description'         => __( 'Breve descrizione', 'ita-entries' ),
			'description_lang'    => __( 'Lingua della descrizione', 'ita-entries' ),
			'ingredients'         => __( 'Ingredienti', 'ita-entries' ),
			'allergens'           => __( 'Allergeni', 'ita-entries' ),
			'country_production'  => __( 'Paese di produzione', 'ita-entries' ),
			'refrigeration'       => __( 'Conservazione', 'ita-entries' ),
			'storage_temperature' => __( 'Temperatura di conservazione', 'ita-entries' ),
			'is_alcoholic'        => __( 'Prodotto alcolico', 'ita-entries' ),
			'abv'                 => __( 'Gradazione alcolica (% vol.)', 'ita-entries' ),
			'usage_notes'         => __( 'Indicazioni per preparazione e servizio', 'ita-entries' ),
			'special_equipment'   => __( 'Servono attrezzature particolari per prepararlo?', 'ita-entries' ),
			'equipment_notes'     => __( 'Quali attrezzature o procedure', 'ita-entries' ),
			'shelf_life'          => __( 'Scadenza o TMC dei campioni', 'ita-entries' ),
			'animal_or_phyto'     => __( 'Ingredienti di origine animale o vegetali con controlli fitosanitari', 'ita-entries' ),
			'contains_animal'     => __( 'Il prodotto contiene carne, pesce, latte o miele?', 'ita-entries' ),
			'contains_plant'      => __( 'Il prodotto contiene frutta, verdura, semi o cereali freschi o non lavorati?', 'ita-entries' ),
			'eu_import_confirmed' => __( 'Il prodotto è già regolarmente in vendita nell\'UE?', 'ita-entries' ),
			'eu_ship_confirmed'   => __( 'Il campione verrà spedito da un operatore che si trova nell\'UE?', 'ita-entries' ),
			'ship_from_country'   => __( 'Paese da cui verrà spedito il campione', 'ita-entries' ),
			'consent_name_photo'  => __( 'Consenso all\'uso di nome e foto', 'ita-entries' ),
			'photo'               => __( 'Foto del prodotto', 'ita-entries' ),
		);
		return $labels[ $field ] ?? $field;
	}

	public static function bracket_label( string $code ): string {
		$labels = array(
			'lt1m'  => __( 'Inferiore a 1 milione di euro', 'ita-entries' ),
			'1m_3m' => __( 'Da 1 a 3 milioni di euro', 'ita-entries' ),
			'3m_5m' => __( 'Da 3 a 5 milioni di euro', 'ita-entries' ),
			'gt5m'  => __( 'Oltre 5 milioni di euro', 'ita-entries' ),
		);
		return $labels[ $code ] ?? $code;
	}

	public static function refrigeration_label( string $code ): string {
		$labels = array(
			'ambient' => __( 'Temperatura ambiente', 'ita-entries' ),
			'fridge'  => __( 'Frigorifero', 'ita-entries' ),
			'freezer' => __( 'Freezer', 'ita-entries' ),
		);
		return $labels[ $code ] ?? $code;
	}

	public static function language_label( string $code ): string {
		return 'en' === $code ? __( 'Inglese', 'ita-entries' ) : __( 'Italiano', 'ita-entries' );
	}

	public static function yes_no_label( string $code ): string {
		if ( 'yes' === $code ) {
			return __( 'Sì', 'ita-entries' );
		}
		return 'no' === $code ? __( 'No', 'ita-entries' ) : '';
	}

	public static function status_label( string $status ): string {
		$labels = array(
			'draft'            => __( 'Bozza', 'ita-entries' ),
			'awaiting_payment' => __( 'In attesa di pagamento', 'ita-entries' ),
			'confirmed'        => __( 'Confermato', 'ita-entries' ),
			'window_assigned'  => __( 'Finestra assegnata', 'ita-entries' ),
			'sample_arrived'   => __( 'Campione arrivato, da controllare', 'ita-entries' ),
			'sample_received'  => __( 'Campione ricevuto', 'ita-entries' ),
			'sample_invalid'   => __( 'Campione non idoneo', 'ita-entries' ),
			'free_expired'     => __( 'Gratuità scaduta', 'ita-entries' ),
			'excluded'         => __( 'Escluso', 'ita-entries' ),
			'in_evaluation'    => __( 'In valutazione', 'ita-entries' ),
			'evaluated'        => __( 'Valutato', 'ita-entries' ),
			'notified'         => __( 'Comunicato privatamente', 'ita-entries' ),
			'published'        => __( 'Pubblicato', 'ita-entries' ),
		);
		return $labels[ $status ] ?? $status;
	}

	public static function eligibility_notice( array $eligibility ): string {
		switch ( $eligibility['status'] ?? '' ) {
			case 'not_eligible':
				$parts = array_map( array( self::class, 'error' ), $eligibility['reasons'] ?? array() );
				return __( 'Con queste risposte il prodotto non può partecipare.', 'ita-entries' ) . ' ' . implode( ' ', $parts );
			case 'needs_answers':
				return __( 'Questo prodotto partecipa solo a determinate condizioni (regolamento, art. 4): rispondi alle domande sulla vendita nell\'UE e sulla spedizione del campione.', 'ita-entries' );
		}
		return '';
	}
}
