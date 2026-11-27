<?php
declare(strict_types=1);

/* Lettura dell'elenco categorie in testo semplice (e dell'elenco 2028 allegato al plugin). */

namespace ITA_Entries;

require __DIR__ . '/../includes/class-category-list.php';

$failures = 0;
$checks   = 0;
$check    = static function ( string $label, $expected, $actual ) use ( &$failures, &$checks ): void {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
	}
};

$r = CategoryList::parse( "# commento\n 1. ACQUE\n\n•  Acque minerali\n- Altre acque [vincoli]\n2) Formaggi [ANIMALE]\n* Freschi\n- Frutta [vegetale]\n- Salse [verifica-animale]\n- Semi [verifica-vegetale]\n- Pane [boh]\nriga strana" );
$check( 'due categorie', 2, count( $r['categories'] ) );
$check( 'nome categoria', 'ACQUE', $r['categories'][0]['name'] );
$check( 'spazi ripuliti', 'Acque minerali', $r['categories'][0]['children'][0]['name'] );
$check( '[vincoli] vale animale', 'animal', $r['categories'][0]['children'][1]['constraint'] );
$check( 'senza segno: nessun vincolo', '', $r['categories'][0]['children'][0]['constraint'] );
$check( 'vegetale', 'plant', $r['categories'][1]['children'][1]['constraint'] );
$check( 'da verificare animale', 'check_animal', $r['categories'][1]['children'][2]['constraint'] );
$check( 'da verificare vegetale', 'check_plant', $r['categories'][1]['children'][3]['constraint'] );
$check( 'segno sconosciuto resta nel nome', 'Pane [boh]', $r['categories'][1]['children'][4]['name'] );
$check( 'vincoli tolti dal nome', 'Altre acque', $r['categories'][0]['children'][1]['name'] );
$check( 'animale su categoria, maiuscole', 'animal', $r['categories'][1]['constraint'] );
$check( 'parentesi come numerazione', 'Formaggi', $r['categories'][1]['name'] );
$check( 'riga non riconosciuta segnalata', 1, count( $r['errors'] ) );

$r = CategoryList::parse( "• Orfana" );
$check( 'sottocategoria senza categoria', 1, count( $r['errors'] ) );

$check( 'apostrofi uguali', true, CategoryList::same( 'Pesce fresco d’acqua dolce', "pesce fresco d'acqua  dolce" ) );

// Elenco 2028 allegato al plugin.
$list = CategoryList::parse( (string) file_get_contents( __DIR__ . '/../data/categorie-2028.txt' ) );
$check( 'elenco 2028 senza errori', array(), $list['errors'] );
$check( 'elenco 2028: 39 categorie', 39, count( $list['categories'] ) );
$subs = array_sum( array_map( static fn( $c ) => count( $c['children'] ), $list['categories'] ) );
$check( 'elenco 2028: 275 sottocategorie', 275, $subs );
$types = array();
foreach ( $list['categories'] as $cat ) {
	$types[] = $cat['constraint'];
	foreach ( $cat['children'] as $child ) {
		$types[] = $child['constraint'];
	}
}
$check( 'elenco 2028: nessun [vincoli] rimasto', false, (bool) preg_match( '/\[vincoli\]/', (string) file_get_contents( __DIR__ . '/../data/categorie-2028.txt' ) ) );
$check( 'elenco 2028: 6 sottocategorie vegetali', 6, count( array_keys( $types, 'plant', true ) ) );
$check( 'elenco 2028: 3 da verificare', 3, count( array_keys( $types, 'check_animal', true ) ) );

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures ? 1 : 0 );
