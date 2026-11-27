<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Finestre di spedizione settimanali (capitolo 5.8): una per settimana, da lunedì a venerdì, dall'apertura
 * delle iscrizioni alla chiusura. Si identificano con la data del lunedì (AAAA-MM-GG). Il gestore le può
 * sospendere o chiudere. Refrigerati e congelati hanno ciascuno un periodo in cui non si spediscono
 * (regolamento artt. 16-17: refrigerati esclusi da giugno ad agosto, congelati da aprile a ottobre).
 * Nessuna dipendenza da WordPress: le date arrivano dalle impostazioni.
 */
final class Windows {

	public const OPEN      = 'open';
	public const SUSPENDED = 'suspended';
	public const CLOSED    = 'closed';

	public const STATUSES = array( self::OPEN, self::SUSPENDED, self::CLOSED );

	/** Conservazioni che hanno un periodo di blocco. */
	public const COLD = array( 'fridge', 'freezer' );

	/**
	 * Lunedì di tutte le settimane tra $start e $end (compresi).
	 *
	 * @return list<string> date AAAA-MM-GG
	 */
	public static function weeks( string $start, string $end ): array {
		$from = self::monday( $start );
		$to   = self::monday( $end );
		$out  = array();
		for ( $d = $from; $d <= $to; $d = $d->modify( '+7 days' ) ) {
			$out[] = $d->format( 'Y-m-d' );
		}
		return $out;
	}

	public static function monday( string $date ): \DateTimeImmutable {
		$d = new \DateTimeImmutable( $date . ' 00:00:00', new \DateTimeZone( 'UTC' ) );
		return $d->modify( '-' . ( (int) $d->format( 'N' ) - 1 ) . ' days' );
	}

	/**
	 * Primo e ultimo giorno utile della settimana: da lunedì a venerdì, ma non prima dell'apertura
	 * né dopo la chiusura.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function span( string $monday, string $start, string $end ): array {
		$friday = ( new \DateTimeImmutable( $monday . ' 00:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( '+4 days' )->format( 'Y-m-d' );
		return array( max( $monday, $start ), min( $friday, $end ) );
	}

	/** La settimana (lunedì-venerdì) tocca il periodo dal $from al $to compresi? */
	public static function in_block( string $monday, string $from, string $to ): bool {
		$friday = ( new \DateTimeImmutable( $monday . ' 00:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( '+4 days' )->format( 'Y-m-d' );
		return $monday <= $to && $friday >= $from;
	}

	/**
	 * Un prodotto con questa conservazione può essere spedito in questa settimana?
	 *
	 * @param array<string,array{0:string,1:string}> $blocks conservazione => [inizio, fine] del blocco
	 */
	public static function compatible( string $monday, string $refrigeration, array $blocks ): bool {
		if ( ! isset( $blocks[ $refrigeration ] ) ) {
			return true;
		}
		return ! self::in_block( $monday, $blocks[ $refrigeration ][0], $blocks[ $refrigeration ][1] );
	}

	/**
	 * Conservazioni non ammesse in questa settimana.
	 *
	 * @param array<string,array{0:string,1:string}> $blocks
	 * @return list<string>
	 */
	public static function excluded( string $monday, array $blocks ): array {
		$out = array();
		foreach ( $blocks as $refrigeration => $span ) {
			if ( self::in_block( $monday, $span[0], $span[1] ) ) {
				$out[] = (string) $refrigeration;
			}
		}
		return $out;
	}

	/** Codice di iscrizione: ITA + anno a due cifre + progressivo a 4 cifre (ITA28-0001). */
	public static function entry_code( int $year, int $number ): string {
		return sprintf( 'ITA%02d-%04d', $year % 100, $number );
	}
}
