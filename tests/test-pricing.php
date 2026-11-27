<?php
declare(strict_types=1);

require __DIR__ . '/../includes/class-pricing.php';

use ITA_Entries\Pricing;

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

function throws( string $label, callable $fn ): void {
	global $failures, $checks;
	++$checks;
	try {
		$fn();
		++$failures;
		fwrite( STDERR, "FALLITO: {$label} (nessuna eccezione)\n" );
	} catch ( InvalidArgumentException $e ) {
		// atteso
	}
}

$pricing = new Pricing( Pricing::default_config() );

// Regolamento v1.0 (artt. 10 e 12): fascia sotto 1 milione, 90 euro, primo prodotto gratuito che NON conta
// per gli sconti. Conferme una alla volta: lo sconto del 30% parte dal 5° prodotto a pagamento (6° totale).
$doc_table = array(
	// totale prodotti, teorico, già versato, dovuto ora, versato dopo
	array( 4, 27000, 18000, 9000, 27000 ),
	array( 5, 36000, 27000, 9000, 36000 ),
	array( 6, 31500, 36000, 0, 36000 ),
	array( 7, 37800, 36000, 1800, 37800 ),
	array( 10, 56700, 50400, 6300, 56700 ),
	array( 11, 54000, 56700, 0, 56700 ),
	array( 20, 102600, 97200, 5400, 102600 ),
	array( 21, 90000, 102600, 0, 102600 ),
);
foreach ( $doc_table as [ $n, $theoretical, $paid, $charge, $paid_after ] ) {
	$q = $pricing->quote( $n, $paid, 'lt1m', 1 );
	check( "{$n} prodotti: teorico", $theoretical, $q['theoretical_cents'] );
	check( "{$n} prodotti: dovuto", $charge, $q['charge_cents'] );
	check( "{$n} prodotti: versato dopo", $paid_after, $q['paid_after_cents'] );
}
check( 'con gratuito, 5 prodotti: nessuno sconto', 0, $pricing->quote( 5, 0, 'lt1m', 1 )['discount_percent'] );
check( 'con gratuito, 6 prodotti: sconto 30%', 30, $pricing->quote( 6, 0, 'lt1m', 1 )['discount_percent'] );

// Altre fasce di fatturato.
check( '5 prodotti (1 gratis), 150 euro', 60000, $pricing->theoretical_cents( 5, '1m_3m', 1 ) );
check( '5 prodotti (1 gratis), 400 euro', 160000, $pricing->theoretical_cents( 5, '3m_5m', 1 ) );
check( '20 prodotti (1 gratis), 850 euro', 969000, $pricing->theoretical_cents( 20, 'gt5m', 1 ) );

// Dal 1 settembre nessun prodotto gratuito.
check( '1 prodotto a pagamento', 9000, $pricing->theoretical_cents( 1, 'lt1m', 0 ) );
check( '5 prodotti a pagamento', 31500, $pricing->theoretical_cents( 5, 'lt1m', 0 ) );

// Primo prodotto gratuito da solo, zero prodotti.
check( 'un solo prodotto gratuito', 0, $pricing->quote( 1, 0, 'lt1m', 1 )['charge_cents'] );
check( 'zero prodotti', 0, $pricing->theoretical_cents( 0, 'lt1m', 0 ) );

// Social Approved: sempre zero, il versato non cambia.
$q = $pricing->quote( 30, 12300, 'gt5m', 0, true );
check( 'social: dovuto', 0, $q['charge_cents'] );
check( 'social: versato dopo', 12300, $q['paid_after_cents'] );

// Soglie degli sconti.
check( 'sconto a 4', 0, $pricing->discount_percent( 4 ) );
check( 'sconto a 5', 30, $pricing->discount_percent( 5 ) );
check( 'sconto a 9', 30, $pricing->discount_percent( 9 ) );
check( 'sconto a 10', 40, $pricing->discount_percent( 10 ) );
check( 'sconto a 19', 40, $pricing->discount_percent( 19 ) );
check( 'sconto a 20', 50, $pricing->discount_percent( 20 ) );
check( 'sconto a 200', 50, $pricing->discount_percent( 200 ) );

// Simulazione: conferme una alla volta, per ogni fascia e con o senza prodotto gratuito.
foreach ( array( 'lt1m', '1m_3m', '3m_5m', 'gt5m' ) as $bracket ) {
	foreach ( array( 0, 1 ) as $free ) {
		$paid_so_far  = 0;
		$sum_charges  = 0;
		for ( $n = 1; $n <= 60; $n++ ) {
			$q = $pricing->quote( $n, $paid_so_far, $bracket, $free );
			check( "{$bracket}/{$free}/{$n}: dovuto mai negativo", true, $q['charge_cents'] >= 0 );
			check( "{$bracket}/{$free}/{$n}: versato non scende", true, $q['paid_after_cents'] >= $paid_so_far );
			$sum_charges += $q['charge_cents'];
			$paid_so_far  = $q['paid_after_cents'];
			check( "{$bracket}/{$free}/{$n}: somma incassi = versato", $paid_so_far, $sum_charges );
		}
	}
}

// Conferma a blocchi: 9 prodotti pagati, poi altri 3 (12 in totale), senza gratuito.
$q9  = $pricing->quote( 9, 0, 'lt1m', 0 );
$q12 = $pricing->quote( 12, $q9['paid_after_cents'], 'lt1m', 0 );
check( 'blocco 9 poi 12: dovuto', 64800 - 56700, $q12['charge_cents'] );

// Dati non validi.
throws( 'fascia sconosciuta', fn() => $pricing->quote( 3, 0, 'xx' ) );
throws( 'prodotti negativi', fn() => $pricing->quote( -1, 0, 'lt1m' ) );
throws( 'versato negativo', fn() => $pricing->quote( 3, -1, 'lt1m' ) );
throws( 'soglie non crescenti', fn() => new Pricing( array(
	'tariffs_cents' => array( 'lt1m' => 9000 ),
	'discounts'     => array( array( 'min_products' => 10, 'percent' => 40 ), array( 'min_products' => 5, 'percent' => 30 ) ),
) ) );
throws( 'percentuale oltre 100', fn() => new Pricing( array(
	'tariffs_cents' => array( 'lt1m' => 9000 ),
	'discounts'     => array( array( 'min_products' => 5, 'percent' => 120 ) ),
) ) );
throws( 'tariffe mancanti', fn() => new Pricing( array( 'discounts' => array() ) ) );

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures > 0 ? 1 : 0 );
