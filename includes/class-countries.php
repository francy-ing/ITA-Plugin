<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Liste dei Paesi per l'ammissibilità (capitolo 5.4, regolamento art. 4). Si modificano da ITA Iscrizioni →
 * Impostazioni (opzione ita_entries_countries); le costanti sono i valori iniziali e il ripiego se l'opzione manca.
 *
 * I Paesi extra-UE "equiparati" sono due elenchi, perché gli accordi non coprono sempre entrambi i tipi di controllo:
 * Norvegia e Islanda seguono le regole sanitarie UE per i prodotti di origine animale, non per i vegetali.
 */
final class Countries {

	public const OPTION = 'ita_entries_countries';

	/** Codice usato dal sito per l'Irlanda del Nord (non è un Paese a sé nelle liste di WooCommerce). */
	public const NORTHERN_IRELAND = 'XI';

	public const EU = array(
		'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
		'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
	);

	/** Extra-UE equiparati per i prodotti di origine animale. */
	public const DIRECT_ANIMAL = array( 'AD', 'CH', 'IS', 'LI', 'MC', 'NO', 'SM', 'VA', self::NORTHERN_IRELAND );

	/** Extra-UE equiparati per i vegetali soggetti a controlli fitosanitari (senza Norvegia e Islanda). */
	public const DIRECT_PLANT = array( 'AD', 'CH', 'LI', 'MC', 'SM', 'VA', self::NORTHERN_IRELAND );

	public const BLOCKED = array( 'RU', 'BY', 'KP', 'IR', 'MM' );

	/** @return array<string,mixed> */
	private static function all(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return array(); // test da terminale, senza WordPress
		}
		$all = get_option( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/** @return list<string> */
	private static function stored( string $key, array $default ): array {
		$all = self::all();
		return isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? array_values( $all[ $key ] ) : $default;
	}

	/** @return list<string> */
	public static function eu(): array {
		return self::stored( 'eu', self::EU );
	}

	/** @return list<string> */
	public static function direct_animal(): array {
		return self::stored( 'direct_animal', self::legacy( self::DIRECT_ANIMAL, array() ) );
	}

	/** @return list<string> */
	public static function direct_plant(): array {
		return self::stored( 'direct_plant', self::legacy( self::DIRECT_PLANT, array( 'NO', 'IS' ) ) );
	}

	/**
	 * Fino alla 0.11 c'era un solo elenco ("direct_extra"): se è salvato, vale come base per entrambi,
	 * con l'aggiunta dei nuovi Paesi (Monaco, Vaticano, Irlanda del Nord) e senza quelli esclusi per il tipo.
	 *
	 * @param list<string> $default
	 * @param list<string> $without
	 * @return list<string>
	 */
	private static function legacy( array $default, array $without ): array {
		$all = self::all();
		if ( ! isset( $all['direct_extra'] ) || ! is_array( $all['direct_extra'] ) ) {
			return $default;
		}
		$list = array_merge( $all['direct_extra'], array( 'MC', 'VA', self::NORTHERN_IRELAND ) );
		return array_values( array_diff( array_unique( $list ), $without ) );
	}

	/**
	 * Paesi da cui un prodotto con questo tipo di vincolo si può spedire direttamente: UE più gli equiparati.
	 *
	 * @return list<string>
	 */
	public static function direct_for( string $type ): array {
		$extra = 'plant' === $type ? self::direct_plant() : self::direct_animal();
		return array_values( array_unique( array_merge( self::eu(), $extra ) ) );
	}

	/** @return list<string> */
	public static function blocked(): array {
		return self::stored( 'blocked', self::BLOCKED );
	}
}
