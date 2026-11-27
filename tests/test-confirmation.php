<?php
declare(strict_types=1);

/* Conferma dei prodotti: gratuità del primo prodotto, Social Approved, importo dovuto per blocchi successivi. */

namespace ITA_Entries;

require __DIR__ . '/../includes/class-pricing.php';
require __DIR__ . '/../includes/class-confirmation.php';

$failures = 0;
$checks   = 0;
$check    = static function ( string $label, $expected, $actual ) use ( &$failures, &$checks ): void {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
	}
};

$p = new Pricing( Pricing::default_config() );

// Primo prodotto entro il 31 agosto: gratuito, si paga zero.
$q = Confirmation::plan( $p, 0, false, 1, 0, 'lt1m', false, true );
$check( 'primo prodotto gratuito', true, $q['grant_free'] );
$check( 'primo prodotto: zero euro', 0, $q['charge_cents'] );

// Primo blocco di 3 entro la data: uno gratuito, due a 90 €.
$q = Confirmation::plan( $p, 0, false, 3, 0, 'lt1m', false, true );
$check( '3 prodotti, uno gratuito', 18000, $q['charge_cents'] );
$check( '3 prodotti: versato dopo', 18000, $q['paid_after_cents'] );

// Secondo blocco: la gratuità è già assegnata, non se ne assegna un'altra ma resta nel conto.
$q = Confirmation::plan( $p, 3, true, 1, 18000, 'lt1m', false, true );
$check( 'gratuità non riassegnata', false, $q['grant_free'] );
$check( '4 prodotti (1 gratis): paga 90', 9000, $q['charge_cents'] );

// Regolamento v1.0: il gratuito non conta per gli sconti. 5° prodotto (4 a pagamento): prezzo pieno.
$q = Confirmation::plan( $p, 4, true, 1, 27000, 'lt1m', false, true );
$check( '5° prodotto: 90 euro', 9000, $q['charge_cents'] );
// 6° prodotto (5 a pagamento): scatta il 30%, il teorico scende sotto il versato → zero.
$q = Confirmation::plan( $p, 5, true, 1, 36000, 'lt1m', false, true );
$check( '6° prodotto a zero', 0, $q['charge_cents'] );
$check( 'versato invariato', 36000, $q['paid_after_cents'] );

// Dopo il 31 agosto: il primo prodotto si paga.
$q = Confirmation::plan( $p, 0, false, 1, 0, 'lt1m', false, false );
$check( 'dopo la data niente gratuità', false, $q['grant_free'] );
$check( 'dopo la data si paga il primo', 9000, $q['charge_cents'] );

// Gratuità assegnata prima della data: resta valida anche per blocchi dopo la data.
$q = Confirmation::plan( $p, 1, true, 1, 0, 'lt1m', false, false );
$check( 'gratuità acquisita resta', 9000, $q['charge_cents'] );

// Social Approved: tutto gratis, nessun prodotto gratuito da marcare.
$q = Confirmation::plan( $p, 0, false, 12, 0, 'gt5m', true, true );
$check( 'social: zero', 0, $q['charge_cents'] );
$check( 'social: nessuna gratuità', false, $q['grant_free'] );

// Fascia oltre 5 milioni, 6 prodotti in un colpo dopo la data: 6 × 850 × 0,70.
$q = Confirmation::plan( $p, 0, false, 6, 0, 'gt5m', false, false );
$check( 'gt5m 6 prodotti', 357000, $q['charge_cents'] );

// Errori.
foreach ( array( array( 0, 0 ), array( -1, 1 ) ) as $bad ) {
	try {
		Confirmation::plan( $p, $bad[0], false, $bad[1], 0, 'lt1m', false, true );
		$check( 'eccezione attesa ' . implode( ',', $bad ), true, false );
	} catch ( \InvalidArgumentException $e ) {
		$check( 'eccezione ' . implode( ',', $bad ), true, true );
	}
}

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures ? 1 : 0 );
