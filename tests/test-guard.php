<?php
declare(strict_types=1);

/* Protezione dai bot: timbro firmato con l'ora in cui il modulo è stato mostrato. */

namespace ITA_Entries;

require __DIR__ . '/../includes/class-guard.php';

$failures = 0;
$checks   = 0;
$check    = static function ( string $label, $expected, $actual ) use ( &$failures, &$checks ): void {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		fwrite( STDERR, "FALLITO: {$label}\n  atteso:   " . var_export( $expected, true ) . "\n  ottenuto: " . var_export( $actual, true ) . "\n" );
	}
};

$key   = 'chiave-di-prova';
$t     = 1800000000;
$stamp = Guard::stamp_value( $t, $key );

$check( 'timbro valido: 40 secondi', 40, Guard::stamp_age( $stamp, $key, $t + 40 ) );
$check( 'inviato subito: 1 secondo', 1, Guard::stamp_age( $stamp, $key, $t + 1 ) );
$check( 'timbro vuoto', null, Guard::stamp_age( '', $key, $t ) );
$check( 'ora alterata', null, Guard::stamp_age( ( $t - 100 ) . substr( $stamp, 10 ), $key, $t + 40 ) );
$check( 'firma alterata', null, Guard::stamp_age( substr( $stamp, 0, -1 ) . ( '0' === substr( $stamp, -1 ) ? '1' : '0' ), $key, $t + 40 ) );
$check( 'altra chiave', null, Guard::stamp_age( $stamp, 'altra', $t + 40 ) );
$check( 'timbro nel futuro', null, Guard::stamp_age( $stamp, $key, $t - 5 ) );
$check( 'formato strano', null, Guard::stamp_age( 'abc.def', $key, $t ) );
$check( 'più di 3 secondi', true, Guard::stamp_age( $stamp, $key, $t + 3 ) >= Guard::MIN_SECONDS );

echo "{$checks} controlli, {$failures} falliti\n";
exit( $failures ? 1 : 0 );
