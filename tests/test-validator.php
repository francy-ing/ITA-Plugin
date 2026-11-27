<?php
declare(strict_types=1);

require __DIR__ . '/../includes/class-countries.php';
require __DIR__ . '/../includes/class-validator.php';

use ITA_Entries\Countries;
use ITA_Entries\Validator;

$failures = 0;
$checks   = 0;

function check( string $label, $expected, $actual ): void {
	global $failures, $checks;
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
	}
}

$brackets  = array( 'lt1m', '1m_3m', '3m_5m', 'gt5m' );
$countries = array( 'IT', 'DE', 'FR', 'US', 'CH', 'RU', 'IN', 'GR' );

// ---- Partita IVA ----
check( 'P.IVA ITA valida', true, Validator::is_valid_vat( 'IT04070800984', 'IT' ) );
check( 'P.IVA checksum errato', false, Validator::is_valid_vat( 'IT04070800985', 'IT' ) );
check( 'P.IVA troppo corta', false, Validator::is_valid_vat( 'IT0407080098', 'IT' ) );
check( 'normalizza con punti e spazi', 'IT04070800984', Validator::normalize_vat( ' it 04070.800984 ', 'IT' ) );
check( 'aggiunge prefisso Paese', 'IT04070800984', Validator::normalize_vat( '04070800984', 'IT' ) );
check( 'prefisso greco', 'EL123456789', Validator::normalize_vat( '123456789', 'GR' ) );
check( 'VAT estero generico', true, Validator::is_valid_vat( 'DE123456789', 'DE' ) );
check( 'VAT estero con simboli', false, Validator::is_valid_vat( 'DE12-34', 'DE' ) );

// ---- Azienda ----
$company = array(
	'company_name'    => 'Birrificio Esempio S.r.l.',
	'country'         => 'it',
	'vat'             => '04070800984',
	'address'         => 'Via Roma 1',
	'city'            => 'Brescia',
	'zip'             => '25100',
	'revenue_bracket' => 'lt1m',
	'billing_same'    => '1',
	'pec'             => 'azienda@pec.it',
	'referent_name'   => 'Mario Rossi',
	'referent_email'  => 'mario@esempio.it',
	'referent_phone'  => '+39 030 123456',
	'language'        => 'it',
	'password'        => 'una-password-lunga-12',
	'password_confirm' => 'una-password-lunga-12',
	'consent_rules'   => '1',
	'consent_clauses' => '1',
	'consent_privacy' => '1',
);
$r = Validator::company( $company, $brackets, $countries );
check( 'azienda valida: nessun errore', array(), $r['errors'] );
check( 'azienda: Paese in maiuscolo', 'IT', $r['clean']['country'] );
check( 'azienda: marketing facoltativo', false, $r['clean']['consent_marketing'] );

$r = Validator::company( array_merge( $company, array( 'company_name' => '' ) ), $brackets, $countries );
check( 'ragione sociale obbligatoria', 'required', $r['errors']['company_name'] ?? null );

$r = Validator::company( array_merge( $company, array( 'vat' => '04070800985' ) ), $brackets, $countries );
check( 'P.IVA non valida', 'invalid_vat', $r['errors']['vat'] ?? null );

$r = Validator::company( array_merge( $company, array( 'revenue_bracket' => 'xx' ) ), $brackets, $countries );
check( 'fascia fatturato non valida', 'invalid_choice', $r['errors']['revenue_bracket'] ?? null );

$r = Validator::company( array_merge( $company, array( 'pec' => '', 'sdi_code' => '' ) ), $brackets, $countries );
check( 'Italia: PEC o codice destinatario', 'pec_or_sdi', $r['errors']['pec'] ?? null );

$r = Validator::company( array_merge( $company, array( 'pec' => '', 'sdi_code' => 'abcdefg' ) ), $brackets, $countries );
check( 'Italia: basta il codice destinatario', array(), $r['errors'] );
check( 'codice destinatario in maiuscolo', 'ABCDEFG', $r['clean']['sdi_code'] );

$r = Validator::company( array_merge( $company, array( 'sdi_code' => '123' ) ), $brackets, $countries );
check( 'codice destinatario non valido', 'invalid_sdi', $r['errors']['sdi_code'] ?? null );

$foreign = array_merge( $company, array( 'country' => 'DE', 'vat' => 'DE123456789', 'pec' => '', 'sdi_code' => '' ) );
check( 'estero: PEC non richiesta', array(), Validator::company( $foreign, $brackets, $countries )['errors'] );

$r = Validator::company( array_merge( $company, array( 'billing_same' => '' ) ), $brackets, $countries );
check( 'fatturazione diversa: indirizzo obbligatorio', 'required', $r['errors']['billing_address'] ?? null );

$r = Validator::company( array_merge( $company, array( 'password' => 'corta' ) ), $brackets, $countries );
check( 'password troppo corta', 'password_short', $r['errors']['password'] ?? null );
$r = Validator::company( array_merge( $company, array( 'password_confirm' => 'una-password-diversa' ) ), $brackets, $countries );
check( 'conferma diversa', 'password_mismatch', $r['errors']['password_confirm'] ?? null );
$r = Validator::company( array_merge( $company, array( 'password' => 'aaaaaaaaaaaaaa', 'password_confirm' => 'aaaaaaaaaaaaaa' ) ), $brackets, $countries );
check( 'password banale', 'password_weak', $r['errors']['password'] ?? null );
$r = Validator::company( array_merge( $company, array( 'password' => 'Password1234', 'password_confirm' => 'Password1234' ) ), $brackets, $countries );
check( 'password comune', 'password_weak', $r['errors']['password'] ?? null );
check( 'password con email', 'password_email', Validator::password_problem( 'mario.rossi-2027!', 'mario.rossi@example.com' ) );
check( 'password buona', '', Validator::password_problem( 'Cavallo-Batteria-27', 'mario.rossi@example.com' ) );
check( 'accenti ammessi', '', Validator::password_problem( 'perché-è-così-2027', '' ) );
check( 'spazi non ammessi', 'password_spaces', Validator::password_problem( 'cavallo batteria graffetta', '' ) );
check( 'spazio iniziale', 'password_spaces', Validator::password_problem( ' Cavallo-Batteria-27', '' ) );

$r = Validator::company( array_merge( $company, array( 'consent_rules' => '', 'consent_privacy' => '' ) ), $brackets, $countries );
check( 'regolamento obbligatorio', 'consent_required', $r['errors']['consent_rules'] ?? null );
check( 'privacy obbligatoria', 'consent_required', $r['errors']['consent_privacy'] ?? null );
$r = Validator::company( array_merge( $company, array( 'consent_clauses' => '' ) ), $brackets, $countries );
check( 'clausole 1341-1342 obbligatorie', 'consent_required', $r['errors']['consent_clauses'] ?? null );

$r = Validator::company( array_merge( $company, array( 'referent_email' => 'non-una-email' ) ), $brackets, $countries );
check( 'email referente non valida', 'invalid_email', $r['errors']['referent_email'] ?? null );

$r = Validator::company( array_merge( $company, array( 'referent_phone' => 'abc' ) ), $brackets, $countries );
check( 'telefono non valido', 'invalid_phone', $r['errors']['referent_phone'] ?? null );

$r = Validator::company( array_merge( $company, array( 'company_name' => '<b>Birra</b> <script>x</script>Srl' ) ), $brackets, $countries );
check( 'tag HTML rimossi', 'Birra xSrl', $r['clean']['company_name'] );

$r = Validator::company( array_merge( $company, array( 'company_name' => str_repeat( 'a', 121 ) ) ), $brackets, $countries );
check( 'nome troppo lungo', 'too_long', $r['errors']['company_name'] ?? null );

// ---- Indirizzo e campi che dipendono dal Paese ----
$it_rules = array(
	'state'     => array( 'required' => true, 'options' => array( 'BS', 'MI', 'RM' ) ),
	'zip'       => array( 'required' => true ),
	'zip_check' => static fn( string $zip ): bool => 1 === preg_match( '/^\d{5}$/', $zip ),
);
$with_state = array_merge( $company, array( 'state' => 'BS' ) );

$r = Validator::company( $with_state, $brackets, $countries, $it_rules );
check( 'Italia: provincia valida, nessun errore', array(), $r['errors'] );
check( 'Italia: provincia salvata', 'BS', $r['clean']['state'] );

$r = Validator::company( $company, $brackets, $countries, $it_rules );
check( 'Italia: provincia obbligatoria', 'required', $r['errors']['state'] ?? null );

$r = Validator::company( array_merge( $company, array( 'state' => 'XX' ) ), $brackets, $countries, $it_rules );
check( 'Italia: provincia inesistente', 'invalid_choice', $r['errors']['state'] ?? null );

$r = Validator::company( array_merge( $with_state, array( 'zip' => '2510' ) ), $brackets, $countries, $it_rules );
check( 'Italia: CAP di 4 cifre non valido', 'invalid_zip', $r['errors']['zip'] ?? null );

$r = Validator::company( array_merge( $with_state, array( 'zip' => '' ) ), $brackets, $countries, $it_rules );
check( 'Italia: CAP obbligatorio', 'required', $r['errors']['zip'] ?? null );

$de_rules = array( 'state' => array( 'required' => false ), 'zip' => array( 'required' => true ), 'zip_check' => static fn( string $zip ): bool => 1 === preg_match( '/^\d{5}$/', $zip ) );
$r        = Validator::company( array_merge( $foreign, array( 'zip' => '10115' ) ), $brackets, $countries, $de_rules );
check( 'Germania: provincia non richiesta', array(), $r['errors'] );

$hk_rules = array( 'state' => array( 'hidden' => true ), 'zip' => array( 'hidden' => true, 'required' => false ) );
$r        = Validator::company( array_merge( $foreign, array( 'zip' => '', 'state' => 'zzz' ) ), $brackets, $countries, $hk_rules );
check( 'Paese senza CAP né provincia: nessun errore', array(), $r['errors'] );
check( 'Paese senza CAP: valori ignorati', array( '', '' ), array( $r['clean']['zip'], $r['clean']['state'] ) );

$r = Validator::company( array_merge( $foreign, array( 'state' => 'Bavaria' ) ), $brackets, $countries, array( 'zip' => array( 'required' => true ) ) );
check( 'Paese senza elenco province: testo libero', 'Bavaria', $r['clean']['state'] );

$r = Validator::company( array_merge( $company, array( 'pec' => 'x@y.it', 'sdi_code' => 'ABCDEFG' ), array( 'country' => 'DE', 'vat' => 'DE123456789' ) ), $brackets, $countries );
check( 'estero: PEC e codice destinatario ignorati', array( '', '' ), array( $r['clean']['pec'], $r['clean']['sdi_code'] ) );
check( 'estero: nessun errore su PEC', array(), $r['errors'] );

$billing = array_merge( $with_state, array( 'billing_same' => '', 'billing_address' => 'Via Milano 2', 'billing_city' => 'Milano', 'billing_state' => 'MI', 'billing_zip' => '2010' ) );
$r       = Validator::company( $billing, $brackets, $countries, $it_rules );
check( 'fatturazione: CAP non valido', 'invalid_zip', $r['errors']['billing_zip'] ?? null );
$r = Validator::company( array_merge( $billing, array( 'billing_zip' => '20100' ) ), $brackets, $countries, $it_rules );
check( 'fatturazione diversa valida', array(), $r['errors'] );
check( 'fatturazione: provincia salvata', 'MI', $r['clean']['billing_state'] );
$r = Validator::company( array_merge( $billing, array( 'billing_same' => '1', 'billing_zip' => 'zzz' ) ), $brackets, $countries, $it_rules );
check( 'fatturazione uguale: campi separati ignorati', array(), $r['errors'] );

// ---- Prodotto ----
$rules = array(
	'subcategories'           => array( 11, 12, 21, 22, 31, 32 ),
	'constraints'             => array( 21 => 'animal', 22 => 'plant', 31 => 'check_animal', 32 => 'check_plant' ),
	'valid_countries'         => array_merge( $countries, array( 'XI', 'NO', 'IS', 'MC' ) ),
	'eu_countries'            => Countries::eu(),
	'direct_animal_countries' => Countries::direct_for( 'animal' ),
	'direct_plant_countries'  => Countries::direct_for( 'plant' ),
	'blocked_countries'       => Countries::blocked(),
);
$entry = array(
	'name'                => 'IPA Luppolata',
	'brand'               => 'Birrificio Esempio',
	'producer'            => 'Birrificio Esempio S.r.l.',
	'subcategory_id'      => '12',
	'description'         => 'Una IPA fresca.',
	'description_lang'    => 'it',
	'ingredients'         => 'Acqua, malto, luppolo, lievito',
	'allergens'           => 'Glutine',
	'country_production'  => 'it',
	'refrigeration'       => 'ambient',
	'storage_temperature' => '10-20 C',
	'is_alcoholic'        => 'yes',
	'abv'                 => '6,5',
	'usage_notes'         => 'Nessuna',
	'special_equipment'   => 'no',
);

$r = Validator::entry( $entry, $rules, true, true );
check( 'prodotto completo: nessun errore', array(), $r['errors'] );
check( 'prodotto: gradazione normalizzata', '6.5', $r['clean']['abv'] );
check( 'prodotto: ammissibile', 'ok', $r['eligibility']['status'] );

$r = Validator::entry( array( 'name' => 'Bozza' ), $rules, false, false );
check( 'bozza: basta il nome', array(), $r['errors'] );
$r = Validator::entry( array( 'name' => '' ), $rules, false, false );
check( 'bozza: il nome serve', 'required', $r['errors']['name'] ?? null );

$r = Validator::entry( array( 'name' => 'Bozza' ), $rules, true, false );
foreach ( array( 'brand', 'producer', 'subcategory_id', 'description', 'ingredients', 'allergens', 'country_production', 'refrigeration', 'storage_temperature', 'is_alcoholic', 'usage_notes', 'special_equipment', 'photo' ) as $field ) {
	check( "conferma: {$field} obbligatorio", 'required', $r['errors'][ $field ] ?? null );
}

$r = Validator::entry( array_merge( $entry, array( 'is_alcoholic' => 'yes', 'abv' => '' ) ), $rules, true, true );
check( 'alcolico: gradazione obbligatoria', 'required', $r['errors']['abv'] ?? null );
$r = Validator::entry( array_merge( $entry, array( 'is_alcoholic' => 'no', 'abv' => '5' ) ), $rules, true, true );
check( 'non alcolico: gradazione ignorata', '', $r['clean']['abv'] );
check( 'non alcolico: nessun errore', array(), $r['errors'] );
$r = Validator::entry( array_merge( $entry, array( 'abv' => '150' ) ), $rules, true, true );
check( 'gradazione oltre 100', 'invalid_number', $r['errors']['abv'] ?? null );

$r = Validator::entry( array_merge( $entry, array( 'subcategory_id' => '999' ) ), $rules, true, true );
check( 'sottocategoria inesistente', 'invalid_choice', $r['errors']['subcategory_id'] ?? null );
$r = Validator::entry( array_merge( $entry, array( 'refrigeration' => 'sauna' ) ), $rules, true, true );
check( 'refrigerazione non valida', 'invalid_choice', $r['errors']['refrigeration'] ?? null );
$r = Validator::entry( array_merge( $entry, array( 'country_production' => 'ZZ' ) ), $rules, true, true );
check( 'Paese non valido', 'invalid_choice', $r['errors']['country_production'] ?? null );

// ---- Ammissibilità per provenienza ----
function elig( array $entry, array $rules, array $override ): array {
	return Validator::entry( array_merge( $entry, $override ), $rules, true, true );
}

$r = elig( $entry, $rules, array( 'country_production' => 'US' ) );
check( 'USA senza vincoli: ammesso', 'ok', $r['eligibility']['status'] );
check( 'USA senza vincoli: niente domande UE', false, $r['eligibility']['needs_eu_import'] );

$r = elig( $entry, $rules, array( 'country_production' => 'US', 'subcategory_id' => '21' ) );
check( 'USA con vincoli: servono risposte', 'needs_answers', $r['eligibility']['status'] );
check( 'USA con vincoli: risposte obbligatorie alla conferma', 'required', $r['errors']['eu_import_confirmed'] ?? null );

$r = elig( $entry, $rules, array( 'country_production' => 'US', 'subcategory_id' => '21', 'eu_import_confirmed' => 'yes', 'eu_ship_confirmed' => 'yes', 'ship_from_country' => 'DE' ) );
check( 'USA, vincolo animale, importato e spedito dall\'UE: ammesso', 'ok', $r['eligibility']['status'] );
check( 'USA ammesso: nessun errore', array(), $r['errors'] );

$r = elig( $entry, $rules, array( 'country_production' => 'US', 'subcategory_id' => '21', 'eu_import_confirmed' => 'no', 'eu_ship_confirmed' => 'yes', 'ship_from_country' => 'DE' ) );
check( 'non importato nell\'UE: escluso', 'not_eligible', $r['eligibility']['status'] );
check( 'motivo importazione', array( 'eu_import_required' ), $r['eligibility']['reasons'] );

$r = elig( $entry, $rules, array( 'country_production' => 'US', 'subcategory_id' => '21', 'eu_import_confirmed' => 'yes', 'eu_ship_confirmed' => 'yes', 'ship_from_country' => 'US' ) );
check( 'spedizione dall\'extra-UE: escluso', 'not_eligible', $r['eligibility']['status'] );
check( 'motivo spedizione', array( 'eu_shipping_required' ), $r['eligibility']['reasons'] );

$r = elig( $entry, $rules, array( 'country_production' => 'CH', 'subcategory_id' => '21' ) );
check( 'Svizzera con vincoli: spedizione diretta ammessa', 'ok', $r['eligibility']['status'] );

$r = elig( $entry, $rules, array( 'country_production' => 'RU' ) );
check( 'Russia, qualsiasi prodotto: servono risposte', 'needs_answers', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'country_production' => 'RU', 'eu_import_confirmed' => 'no', 'eu_ship_confirmed' => 'no' ) );
check( 'Russia, risposte negative: escluso', 'not_eligible', $r['eligibility']['status'] );
check( 'Russia: entrambi i motivi', array( 'eu_import_required', 'eu_shipping_required' ), $r['eligibility']['reasons'] );
$r = elig( $entry, $rules, array( 'country_production' => 'RU', 'eu_import_confirmed' => 'yes', 'eu_ship_confirmed' => 'yes', 'ship_from_country' => 'FR' ) );
check( 'Russia, importato e spedito dall\'UE: ammesso', 'ok', $r['eligibility']['status'] );

$r = elig( $entry, $rules, array( 'country_production' => 'IN', 'subcategory_id' => '21' ) );
check( 'India con vincoli: servono risposte', 'needs_answers', $r['eligibility']['status'] );

$r = Validator::entry( array_merge( $entry, array( 'country_production' => '' ) ), $rules, false, false );
check( 'Paese non indicato: ammissibilità sconosciuta', 'unknown', $r['eligibility']['status'] );

check( 'elenco UE: 27 Paesi', 27, count( Countries::eu() ) );
check( 'equiparati animale: UE più 9', 36, count( Countries::direct_for( 'animal' ) ) );
check( 'equiparati vegetale: UE più 7', 34, count( Countries::direct_for( 'plant' ) ) );

// Vincoli per tipo (26 nov): Norvegia e Islanda equiparate per l'animale, non per i vegetali.
$r = elig( $entry, $rules, array( 'country_production' => 'NO', 'subcategory_id' => '21' ) );
check( 'Norvegia, pesce: diretto', 'ok', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'country_production' => 'NO', 'subcategory_id' => '22' ) );
check( 'Norvegia, frutta fresca: condizioni', 'needs_answers', $r['eligibility']['status'] );
check( 'tipo vegetale', 'plant', $r['eligibility']['type'] );
$r = elig( $entry, $rules, array( 'country_production' => 'XI', 'subcategory_id' => '22' ) );
check( 'Irlanda del Nord, frutta: diretto', 'ok', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'country_production' => 'MC', 'subcategory_id' => '21' ) );
check( 'Monaco, carne: diretto', 'ok', $r['eligibility']['status'] );

// Sottocategorie "da verificare": decide la risposta alla domanda specifica.
$r = Validator::entry( array_merge( $entry, array( 'subcategory_id' => '31', 'country_production' => 'US' ) ), $rules, true, true );
check( 'da verificare: domanda obbligatoria', 'required', $r['errors']['contains_animal'] ?? null );
$r = elig( $entry, $rules, array( 'subcategory_id' => '31', 'country_production' => 'US', 'contains_animal' => 'no' ) );
check( 'da verificare, risposta no: nessun vincolo', 'ok', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'subcategory_id' => '31', 'country_production' => 'US', 'contains_animal' => 'yes' ) );
check( 'da verificare, risposta sì: condizioni', 'needs_answers', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'subcategory_id' => '32', 'country_production' => 'IS', 'contains_plant' => 'yes' ) );
check( 'Islanda, vegetale da verificare con sì: condizioni', 'needs_answers', $r['eligibility']['status'] );
$r = elig( $entry, $rules, array( 'subcategory_id' => '12', 'contains_animal' => 'yes' ) );
check( 'domanda ignorata se la categoria non la prevede', '', $r['clean']['contains_animal'] );
$r = elig( $entry, $rules, array( 'subcategory_id' => '11', 'country_production' => 'RU' ) );
check( 'Russia senza vincoli: condizioni comunque', 'needs_answers', $r['eligibility']['status'] );
check( 'Russia: segnalata come bloccata', true, $r['eligibility']['blocked'] );

// Attrezzature particolari: con "sì" serve la descrizione; scadenza/TMC facoltativa.
$r = Validator::entry( array_merge( $entry, array( 'special_equipment' => 'yes', 'equipment_notes' => '' ) ), $rules, true, true );
check( 'attrezzature sì senza descrizione', 'required', $r['errors']['equipment_notes'] ?? null );
$r = Validator::entry( array_merge( $entry, array( 'special_equipment' => 'yes', 'equipment_notes' => 'Forno a vapore' ) ), $rules, true, true );
check( 'attrezzature sì con descrizione', array(), $r['errors'] );
check( 'scadenza facoltativa', false, isset( $r['errors']['shelf_life'] ) );

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures > 0 ? 1 : 0 );
