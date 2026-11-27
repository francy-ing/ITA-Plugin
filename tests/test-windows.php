<?php
declare(strict_types=1);

/* Finestre settimanali, periodi senza refrigerati e congelati, codice di iscrizione. */

namespace ITA_Entries;

require __DIR__ . '/../includes/class-windows.php';

$failures = 0;
$checks   = 0;
$check    = static function ( string $label, $expected, $actual ) use ( &$failures, &$checks ): void {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
	}
};

$start = '2027-01-07'; // giovedì
$end   = '2027-11-26'; // venerdì

$weeks = Windows::weeks( $start, $end );
$check( 'prima settimana: lunedì 4 gennaio', '2027-01-04', $weeks[0] );
$check( 'ultima settimana: lunedì 22 novembre', '2027-11-22', end( $weeks ) );
$check( 'numero di settimane', 47, count( $weeks ) );
$check( 'lunedì di una domenica', '2027-01-04', Windows::monday( '2027-01-10' )->format( 'Y-m-d' ) );

$check( 'prima settimana parte dall\'apertura', array( '2027-01-07', '2027-01-08' ), Windows::span( '2027-01-04', $start, $end ) );
$check( 'settimana piena', array( '2027-03-01', '2027-03-05' ), Windows::span( '2027-03-01', $start, $end ) );
$check( 'ultima settimana fino alla chiusura', array( '2027-11-22', '2027-11-26' ), Windows::span( '2027-11-22', $start, $end ) );

// Regolamento artt. 16-17: refrigerati bloccati 1/6-31/8, congelati 1/4-31/10.
$blocks = array(
	'fridge'  => array( '2027-06-01', '2027-08-31' ),
	'freezer' => array( '2027-04-01', '2027-10-31' ),
);
$check( 'settimana prima dell\'estate: frigo ammesso', true, Windows::compatible( '2027-05-24', 'fridge', $blocks ) );
$check( 'settimana a cavallo dell\'1 giugno: frigo no', false, Windows::compatible( '2027-05-31', 'fridge', $blocks ) );
$check( 'luglio: freezer no', false, Windows::compatible( '2027-07-12', 'freezer', $blocks ) );
$check( 'luglio: ambiente sì', true, Windows::compatible( '2027-07-12', 'ambient', $blocks ) );
$check( 'settimana del 30 agosto: frigo no', false, Windows::compatible( '2027-08-30', 'fridge', $blocks ) );
$check( 'settimana del 6 settembre: frigo sì', true, Windows::compatible( '2027-09-06', 'fridge', $blocks ) );
$check( 'settimana del 22 marzo: freezer sì', true, Windows::compatible( '2027-03-22', 'freezer', $blocks ) );
$check( 'settimana del 29 marzo (tocca l\'1 aprile): freezer no', false, Windows::compatible( '2027-03-29', 'freezer', $blocks ) );
$check( 'aprile: frigo sì', true, Windows::compatible( '2027-04-12', 'fridge', $blocks ) );
$check( 'settembre: freezer no', false, Windows::compatible( '2027-09-06', 'freezer', $blocks ) );
$check( 'settimana del 25 ottobre: freezer no', false, Windows::compatible( '2027-10-25', 'freezer', $blocks ) );
$check( 'settimana del 1 novembre: freezer sì', true, Windows::compatible( '2027-11-01', 'freezer', $blocks ) );
$check( 'gennaio: tutto ammesso', array(), Windows::excluded( '2027-01-11', $blocks ) );
$check( 'aprile: niente congelati', array( 'freezer' ), Windows::excluded( '2027-04-12', $blocks ) );
$check( 'luglio: niente refrigerati e congelati', array( 'fridge', 'freezer' ), Windows::excluded( '2027-07-12', $blocks ) );
$check( 'senza blocchi: tutto ammesso', true, Windows::compatible( '2027-07-12', 'freezer', array() ) );

$check( 'codice', 'ITA28-0001', Windows::entry_code( 2028, 1 ) );
$check( 'codice a 4 cifre', 'ITA28-0123', Windows::entry_code( 2028, 123 ) );
$check( 'oltre 9999', 'ITA29-10000', Windows::entry_code( 2029, 10000 ) );

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures ? 1 : 0 );
