<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Validazione di aziende e prodotti, senza dipendenze da WordPress.
 * Gli errori sono codici: i testi si traducono nello strato che li mostra.
 */
final class Validator {

	public const REFRIGERATION = array( 'ambient', 'fridge', 'freezer' );
	public const LANGUAGES     = array( 'it', 'en' );

	public const ENTRY_FIELDS = array(
		'name', 'brand', 'producer', 'subcategory_id', 'description', 'description_lang', 'ingredients',
		'allergens', 'country_production', 'refrigeration', 'storage_temperature', 'is_alcoholic', 'abv',
		'usage_notes', 'special_equipment', 'equipment_notes', 'shelf_life', 'contains_animal', 'contains_plant', 'eu_import_confirmed', 'eu_ship_confirmed', 'ship_from_country',
		'consent_name_photo',
	);

	/**
	 * @param list<string> $brackets  codici delle fasce di fatturato ammesse
	 * @param list<string> $countries codici ISO dei Paesi ammessi
	 * @return array{clean:array<string,mixed>,errors:array<string,string>}
	 */
	public static function company( array $in, array $brackets, array $countries, array $address_rules = array() ): array {
		$e = array();
		$c = array();

		$in['country'] = self::upper( $in['country'] ?? '' );

		$c['company_name'] = self::text( $in, 'company_name', 120, $e, true );
		$c['country']      = self::choice( $in, 'country', $countries, $e, true );
		$c['vat']          = self::vat( $in['vat'] ?? '', $c['country'], $e );
		$c                += self::address( $in, '', $address_rules, $e, true );
		$c['revenue_bracket'] = self::choice( $in, 'revenue_bracket', $brackets, $e, true );

		$c['billing_same'] = self::flag( $in, 'billing_same' );
		$c                += self::address( $in, 'billing_', $address_rules, $e, ! $c['billing_same'] );

		$c['pec']      = '';
		$c['sdi_code'] = '';
		if ( 'IT' === $c['country'] ) {
			$c['pec'] = self::text( $in, 'pec', 120, $e );
			if ( '' !== $c['pec'] && ! self::is_email( $c['pec'] ) ) {
				$e['pec'] = 'invalid_email';
			}
			$sdi = self::upper( $in['sdi_code'] ?? '' );
			if ( '' !== $sdi && 1 !== preg_match( '/^[A-Z0-9]{7}$/', $sdi ) ) {
				$e['sdi_code'] = 'invalid_sdi';
			}
			$c['sdi_code'] = $sdi;
			if ( '' === $c['pec'] && '' === $sdi ) {
				$e['pec'] = 'pec_or_sdi';
			}
		}

		$c['referent_name']  = self::text( $in, 'referent_name', 100, $e, true );
		$c['referent_email'] = self::text( $in, 'referent_email', 100, $e, true );
		if ( '' !== $c['referent_email'] && ! self::is_email( $c['referent_email'] ) ) {
			$e['referent_email'] = 'invalid_email';
		}
		$c['referent_phone'] = self::text( $in, 'referent_phone', 25, $e, true );
		if ( '' !== $c['referent_phone'] && 1 !== preg_match( '/^[0-9+().\s-]{6,25}$/', $c['referent_phone'] ) ) {
			$e['referent_phone'] = 'invalid_phone';
		}
		$c['language'] = self::choice( $in, 'language', self::LANGUAGES, $e, true );

		$password = is_string( $in['password'] ?? null ) ? $in['password'] : '';
		$confirm  = is_string( $in['password_confirm'] ?? null ) ? $in['password_confirm'] : '';
		$weak     = self::password_problem( $password, (string) $c['referent_email'] );
		if ( '' !== $weak ) {
			$e['password'] = $weak;
		} elseif ( $password !== $confirm ) {
			$e['password_confirm'] = 'password_mismatch';
		}
		$c['password'] = $password;

		$c['consent_rules']     = self::flag( $in, 'consent_rules' );
		$c['consent_clauses']   = self::flag( $in, 'consent_clauses' );
		$c['consent_privacy']   = self::flag( $in, 'consent_privacy' );
		$c['consent_marketing'] = self::flag( $in, 'consent_marketing' );
		foreach ( array( 'consent_rules', 'consent_clauses', 'consent_privacy' ) as $consent ) {
			if ( ! $c[ $consent ] ) {
				$e[ $consent ] = 'consent_required';
			}
		}

		return array( 'clean' => $c, 'errors' => $e );
	}

	/**
	 * @param array<string,mixed> $rules subcategories, constraints (id sottocategoria => animal|plant|check_animal|check_plant),
	 *                                   valid_countries, eu_countries, direct_animal_countries, direct_plant_countries,
	 *                                   blocked_countries
	 * @param bool                $complete true per la conferma: tutti i campi obbligatori
	 * @return array{clean:array<string,mixed>,errors:array<string,string>,eligibility:array<string,mixed>}
	 */
	public static function entry( array $in, array $rules, bool $complete, bool $has_photo ): array {
		$e = array();
		$c = array();

		$in['country_production'] = self::upper( $in['country_production'] ?? '' );
		$in['ship_from_country']  = self::upper( $in['ship_from_country'] ?? '' );
		$countries                = $rules['valid_countries'] ?? array();

		$c['name']     = self::text( $in, 'name', 150, $e, true );
		$c['brand']    = self::text( $in, 'brand', 100, $e, $complete );
		$c['producer'] = self::text( $in, 'producer', 150, $e, $complete );

		$sub_raw = $in['subcategory_id'] ?? '';
		$sub     = ( is_scalar( $sub_raw ) && ctype_digit( (string) $sub_raw ) ) ? (int) $sub_raw : 0;
		if ( $sub > 0 && ! in_array( $sub, $rules['subcategories'] ?? array(), true ) ) {
			$e['subcategory_id'] = 'invalid_choice';
			$sub                 = 0;
		} elseif ( 0 === $sub && $complete ) {
			$e['subcategory_id'] = 'required';
		}
		$c['subcategory_id'] = $sub;

		$c['description']      = self::text( $in, 'description', 1000, $e, $complete );
		$c['description_lang'] = self::choice( $in, 'description_lang', self::LANGUAGES, $e, $complete );
		$c['ingredients']      = self::text( $in, 'ingredients', 2000, $e, $complete );
		$c['allergens']        = self::text( $in, 'allergens', 500, $e, $complete );
		$c['country_production'] = self::choice( $in, 'country_production', $countries, $e, $complete );
		$c['refrigeration']    = self::choice( $in, 'refrigeration', self::REFRIGERATION, $e, $complete );
		$c['storage_temperature'] = self::text( $in, 'storage_temperature', 60, $e, $complete );
		$c['is_alcoholic']     = self::yes_no( $in, 'is_alcoholic', $e, $complete );
		$c['abv']              = self::abv( $in, $c['is_alcoholic'], $e, $complete );
		$c['usage_notes']      = self::text( $in, 'usage_notes', 1000, $e, $complete );
		// Regolamento art. 5 e richieste di Simone: attrezzature particolari (descrizione se "sì") e scadenza/TMC facoltativa.
		$c['special_equipment'] = self::yes_no( $in, 'special_equipment', $e, $complete );
		$c['equipment_notes']   = self::text( $in, 'equipment_notes', 500, $e, $complete && 'yes' === $c['special_equipment'] );
		$c['shelf_life']        = self::text( $in, 'shelf_life', 80, $e, false );
		// Vincoli di provenienza: decide la sottocategoria. Solo per quelle "da verificare" una domanda specifica.
		$constraint             = (string) ( $rules['constraints'][ $sub ] ?? '' );
		$c['contains_animal']   = 'check_animal' === $constraint ? self::yes_no( $in, 'contains_animal', $e, $complete ) : '';
		$c['contains_plant']    = 'check_plant' === $constraint ? self::yes_no( $in, 'contains_plant', $e, $complete ) : '';
		$c['eu_import_confirmed'] = self::yes_no( $in, 'eu_import_confirmed', $e, false );
		$c['eu_ship_confirmed']   = self::yes_no( $in, 'eu_ship_confirmed', $e, false );
		$c['ship_from_country']   = self::choice( $in, 'ship_from_country', $countries, $e, false );
		$c['consent_name_photo']  = self::flag( $in, 'consent_name_photo' );

		$eligibility = self::eligibility( $c, $rules );

		if ( $complete && $eligibility['needs_eu_import'] ) {
			foreach ( array( 'eu_import_confirmed', 'eu_ship_confirmed', 'ship_from_country' ) as $field ) {
				if ( '' === $c[ $field ] ) {
					$e[ $field ] = 'required';
				}
			}
		}
		if ( $complete && ! $has_photo ) {
			$e['photo'] = 'required';
		}

		return array( 'clean' => $c, 'errors' => $e, 'eligibility' => $eligibility );
	}

	/** Password più usate in assoluto (anche con 12 caratteri o più): rifiutate. */
	private const COMMON_PASSWORDS = array(
		'123456789012', '1234567890123', 'qwertyuiopas', 'password1234', 'passwordpassword', 'iloveyou1234',
		'qwerty123456', '111111111111', '000000000000', 'abcdefghijkl', 'abc123abc123', 'passw0rd1234',
	);

	/**
	 * Regole per la password: niente spazi, lunghezza (la cosa che conta di più), niente password banali, diversa dall'email.
	 * Nessun obbligo di simboli o numeri: rendono le password più difficili da ricordare, non più sicure.
	 *
	 * @return string codice errore, vuoto se va bene
	 */
	public static function password_problem( string $password, string $email = '' ): string {
		if ( 1 === preg_match( '/\s/u', $password ) ) {
			return 'password_spaces';
		}
		if ( mb_strlen( $password ) < 12 ) {
			return 'password_short';
		}
		$lower = mb_strtolower( $password );
		if ( count( array_unique( mb_str_split( $lower ) ) ) < 5 || in_array( $lower, self::COMMON_PASSWORDS, true ) ) {
			return 'password_weak';
		}
		if ( '' !== $email ) {
			$email = mb_strtolower( $email );
			$local = (string) strstr( $email, '@', true );
			if ( $lower === $email || ( mb_strlen( $local ) >= 4 && false !== mb_strpos( $lower, $local ) ) ) {
				return 'password_email';
			}
		}
		return '';
	}

	/** Tipi di vincolo: animale (controlli veterinari) o vegetale (controlli fitosanitari). */
	public const CONSTRAINTS = array( 'animal', 'plant', 'check_animal', 'check_plant' );

	/**
	 * Tipo di vincolo effettivo del prodotto: quello della sottocategoria, oppure, per le sottocategorie
	 * "da verificare", quello che scatta se l'azienda risponde sì alla domanda specifica. Vuoto = nessun vincolo.
	 */
	public static function constraint_type( array $c, array $rules ): string {
		$constraint = (string) ( $rules['constraints'][ $c['subcategory_id'] ?? 0 ] ?? '' );
		if ( 'animal' === $constraint || 'plant' === $constraint ) {
			return $constraint;
		}
		if ( 'check_animal' === $constraint && 'yes' === ( $c['contains_animal'] ?? '' ) ) {
			return 'animal';
		}
		if ( 'check_plant' === $constraint && 'yes' === ( $c['contains_plant'] ?? '' ) ) {
			return 'plant';
		}
		return '';
	}

	/**
	 * Ammissibilità per provenienza (regolamento art. 4): un prodotto con vincolo fatto in un Paese che non è UE
	 * né equiparato per quel tipo di vincolo, e qualsiasi prodotto da un Paese bloccato, partecipa solo se già
	 * immesso nel mercato UE e spedito dall'UE.
	 *
	 * @return array{status:string,needs_eu_import:bool,reasons:list<string>,type:string,blocked:bool}
	 */
	public static function eligibility( array $c, array $rules ): array {
		$country = (string) ( $c['country_production'] ?? '' );
		$type    = self::constraint_type( $c, $rules );
		if ( '' === $country ) {
			return array( 'status' => 'unknown', 'needs_eu_import' => false, 'reasons' => array(), 'type' => $type, 'blocked' => false );
		}

		$blocked = in_array( $country, $rules['blocked_countries'] ?? array(), true );
		$direct  = '' !== $type && in_array( $country, $rules[ 'direct_' . $type . '_countries' ] ?? array(), true );
		$needs   = $blocked || ( '' !== $type && ! $direct );

		if ( ! $needs ) {
			return array( 'status' => 'ok', 'needs_eu_import' => false, 'reasons' => array(), 'type' => $type, 'blocked' => false );
		}

		$import  = (string) ( $c['eu_import_confirmed'] ?? '' );
		$ship    = (string) ( $c['eu_ship_confirmed'] ?? '' );
		$from    = (string) ( $c['ship_from_country'] ?? '' );
		$reasons = array();
		$pending = false;

		if ( 'no' === $import ) {
			$reasons[] = 'eu_import_required';
		} elseif ( '' === $import ) {
			$pending = true;
		}

		if ( 'no' === $ship ) {
			$reasons[] = 'eu_shipping_required';
		} elseif ( '' === $ship ) {
			$pending = true;
		} elseif ( '' === $from ) {
			$pending = true;
		} elseif ( ! in_array( $from, $rules['eu_countries'] ?? array(), true ) ) {
			$reasons[] = 'eu_shipping_required';
		}

		$status = $reasons ? 'not_eligible' : ( $pending ? 'needs_answers' : 'ok' );
		return array( 'status' => $status, 'needs_eu_import' => true, 'reasons' => $reasons, 'type' => $type, 'blocked' => $blocked );
	}

	public static function normalize_vat( string $vat, string $country ): string {
		$v = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $vat ) ?? '' );
		if ( '' === $v ) {
			return '';
		}
		if ( 1 !== preg_match( '/^[A-Z]{2}/', $v ) && '' !== $country ) {
			$v = ( 'GR' === $country ? 'EL' : $country ) . $v;
		}
		return $v;
	}

	public static function is_valid_vat( string $vat, string $country ): bool {
		if ( 'IT' === $country ) {
			return 1 === preg_match( '/^IT\d{11}$/', $vat ) && self::italian_vat_checksum( substr( $vat, 2 ) );
		}
		return 1 === preg_match( '/^[A-Z0-9]{4,20}$/', $vat );
	}

	private static function italian_vat_checksum( string $digits ): bool {
		$sum = 0;
		for ( $i = 0; $i < 10; $i++ ) {
			$d = (int) $digits[ $i ];
			if ( 1 === $i % 2 ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum += $d;
		}
		return ( 10 - $sum % 10 ) % 10 === (int) $digits[10];
	}

	/**
	 * Indirizzo adattato al Paese. $rules: city/state/zip con hidden e required, state con options
	 * (elenco dei codici ammessi), zip_check (callable) per il formato del codice postale.
	 *
	 * @return array<string,string>
	 */
	private static function address( array $in, string $p, array $rules, array &$e, bool $enabled ): array {
		$out = array(
			$p . 'address' => '',
			$p . 'city'    => '',
			$p . 'state'   => '',
			$p . 'zip'     => '',
		);
		if ( ! $enabled ) {
			return $out;
		}
		$city  = $rules['city'] ?? array();
		$state = $rules['state'] ?? array();
		$zip   = $rules['zip'] ?? array();

		$out[ $p . 'address' ] = self::text( $in, $p . 'address', 150, $e, true );

		if ( empty( $city['hidden'] ) ) {
			$out[ $p . 'city' ] = self::text( $in, $p . 'city', 80, $e, $city['required'] ?? true );
		}

		if ( empty( $state['hidden'] ) ) {
			$options = $state['options'] ?? null;
			if ( is_array( $options ) && array() !== $options ) {
				$out[ $p . 'state' ] = self::choice( $in, $p . 'state', $options, $e, $state['required'] ?? false );
			} else {
				$out[ $p . 'state' ] = self::text( $in, $p . 'state', 80, $e, false );
			}
		}

		if ( empty( $zip['hidden'] ) ) {
			$out[ $p . 'zip' ] = self::text( $in, $p . 'zip', 20, $e, $zip['required'] ?? true );
			$check             = $rules['zip_check'] ?? null;
			if ( '' !== $out[ $p . 'zip' ] && ! isset( $e[ $p . 'zip' ] ) && is_callable( $check ) && ! $check( $out[ $p . 'zip' ] ) ) {
				$e[ $p . 'zip' ] = 'invalid_zip';
			}
		}
		return $out;
	}

	private static function vat( $raw, string $country, array &$errors ): string {
		$vat = self::normalize_vat( is_scalar( $raw ) ? (string) $raw : '', $country );
		if ( '' === $vat ) {
			$errors['vat'] = 'required';
		} elseif ( ! self::is_valid_vat( $vat, $country ) ) {
			$errors['vat'] = 'invalid_vat';
		}
		return $vat;
	}

	private static function text( array $in, string $key, int $max, array &$errors, bool $required = false ): string {
		$raw   = $in[ $key ] ?? '';
		$value = is_scalar( $raw ) ? trim( strip_tags( (string) $raw ) ) : '';
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value ) ?? '';
		if ( '' === $value ) {
			if ( $required ) {
				$errors[ $key ] = 'required';
			}
			return '';
		}
		if ( mb_strlen( $value ) > $max ) {
			$errors[ $key ] = 'too_long';
			return mb_substr( $value, 0, $max );
		}
		return $value;
	}

	private static function choice( array $in, string $key, array $allowed, array &$errors, bool $required ): string {
		$raw   = $in[ $key ] ?? '';
		$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $value ) {
			if ( $required ) {
				$errors[ $key ] = 'required';
			}
			return '';
		}
		if ( ! in_array( $value, $allowed, true ) ) {
			$errors[ $key ] = 'invalid_choice';
			return '';
		}
		return $value;
	}

	private static function yes_no( array $in, string $key, array &$errors, bool $required ): string {
		return self::choice( $in, $key, array( 'yes', 'no' ), $errors, $required );
	}

	private static function abv( array $in, string $alcoholic, array &$errors, bool $complete ): string {
		if ( 'yes' !== $alcoholic ) {
			return '';
		}
		$raw = is_scalar( $in['abv'] ?? null ) ? str_replace( ',', '.', trim( (string) $in['abv'] ) ) : '';
		if ( '' === $raw ) {
			if ( $complete ) {
				$errors['abv'] = 'required';
			}
			return '';
		}
		if ( ! is_numeric( $raw ) || (float) $raw <= 0 || (float) $raw > 100 ) {
			$errors['abv'] = 'invalid_number';
			return '';
		}
		return rtrim( rtrim( number_format( (float) $raw, 2, '.', '' ), '0' ), '.' );
	}

	private static function flag( array $in, string $key ): bool {
		$value = $in[ $key ] ?? '';
		return is_scalar( $value ) && in_array( strtolower( (string) $value ), array( '1', 'on', 'yes', 'true' ), true );
	}

	private static function upper( $value ): string {
		return is_scalar( $value ) ? strtoupper( trim( (string) $value ) ) : '';
	}

	private static function is_email( string $value ): bool {
		return false !== filter_var( $value, FILTER_VALIDATE_EMAIL );
	}
}
