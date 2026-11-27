<?php
declare(strict_types=1);

/*
 * Conversione delle categorie tra lingue (Data::term_canonical, term_localized, term_restricted),
 * con WordPress e WPML simulati: sottocategoria "Salame" id 10 (IT) = "Salami" id 20 (EN),
 * categoria "Salumi" id 1 (IT, con vincoli) = "Cured meats" id 2 (EN, flag non copiato).
 */

namespace {
	class WP_Term {
		public int $term_id;
		public int $parent;
		public function __construct( int $id, int $parent ) {
			$this->term_id = $id;
			$this->parent  = $parent;
		}
	}

	$GLOBALS['wpml_on']   = false;
	$GLOBALS['wpml_lang'] = 'en';
	const ITA_PAIRS       = array( 10 => 20, 1 => 2 ); // id IT => id EN

	function apply_filters( string $hook, $value, ...$args ) {
		if ( ! $GLOBALS['wpml_on'] ) {
			return $value; // filtro non registrato: WordPress restituisce il valore ricevuto
		}
		if ( 'wpml_default_language' === $hook ) {
			return 'it';
		}
		if ( 'wpml_object_id' === $hook ) {
			$lang = $args[2] ?? $GLOBALS['wpml_lang'];
			$lang = $lang ?? $GLOBALS['wpml_lang'];
			$en_to_it = array_flip( ITA_PAIRS );
			if ( 'it' === $lang ) {
				return $en_to_it[ $value ] ?? $value;
			}
			return ITA_PAIRS[ $value ] ?? ( in_array( $value, ITA_PAIRS, true ) ? $value : ( $args[1] ? $value : null ) );
		}
		return $value;
	}

	function get_term_meta( int $id, string $key, bool $single ) {
		return 'ita_restricted' === $key && 1 === $id;
	}
}

namespace ITA_Entries {
	require __DIR__ . '/../includes/class-data.php';

	$failures = 0;
	$checks   = 0;
	$check    = static function ( string $label, $expected, $actual ) use ( &$failures, &$checks ): void {
		++$checks;
		if ( $expected !== $actual ) {
			++$failures;
			fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
		}
	};

	// Senza WPML: gli id restano quelli che sono.
	$check( 'senza WPML canonical', 20, Data::term_canonical( 20 ) );
	$check( 'senza WPML localized', 10, Data::term_localized( 10 ) );
	$check( 'senza WPML vincoli dal padre', true, Data::term_restricted( new \WP_Term( 10, 1 ) ) );
	$check( 'id zero invariato', 0, Data::term_canonical( 0 ) );

	// Con WPML, navigazione in inglese.
	$GLOBALS['wpml_on'] = true;
	$check( 'EN → IT al salvataggio', 10, Data::term_canonical( 20 ) );
	$check( 'IT resta IT al salvataggio', 10, Data::term_canonical( 10 ) );
	$check( 'IT → EN nel modulo', 20, Data::term_localized( 10 ) );
	$check( 'non tradotta: resta l\'originale', 99, Data::term_localized( 99 ) );
	$check( 'vincoli letti dall\'originale anche su termine EN', true, Data::term_restricted( new \WP_Term( 20, 2 ) ) );
	$check( 'categoria senza vincoli', false, Data::term_restricted( new \WP_Term( 30, 3 ) ) );

	// Andata e ritorno: quello che si salva e si rilegge è la stessa sottocategoria.
	$check( 'andata e ritorno EN', 20, Data::term_localized( Data::term_canonical( 20 ) ) );
	$GLOBALS['wpml_lang'] = 'it';
	$check( 'andata e ritorno IT', 10, Data::term_localized( Data::term_canonical( 10 ) ) );

	echo "{$checks} controlli, {$failures} falliti\n";
	exit( $failures ? 1 : 0 );
}
