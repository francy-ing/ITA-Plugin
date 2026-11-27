<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Motore dei prezzi: nessuna dipendenza da WordPress, tutti gli importi in centesimi di euro, IVA esclusa.
 */
final class Pricing {

	/** @var array<string,int> fascia di fatturato => tariffa per prodotto, in centesimi */
	private array $tariffs;

	/** @var list<array{min_products:int,percent:int}> ordinati per min_products crescente */
	private array $discounts;

	public function __construct( array $config ) {
		$tariffs = $config['tariffs_cents'] ?? null;
		$tiers   = $config['discounts'] ?? null;

		if ( ! is_array( $tariffs ) || array() === $tariffs ) {
			throw new \InvalidArgumentException( 'Tariffe mancanti.' );
		}
		foreach ( $tariffs as $bracket => $cents ) {
			if ( ! is_string( $bracket ) || ! is_int( $cents ) || $cents < 0 ) {
				throw new \InvalidArgumentException( "Tariffa non valida per la fascia {$bracket}." );
			}
		}
		if ( ! is_array( $tiers ) ) {
			throw new \InvalidArgumentException( 'Sconti mancanti.' );
		}

		$previous_min = 0;
		foreach ( $tiers as $tier ) {
			$min     = $tier['min_products'] ?? null;
			$percent = $tier['percent'] ?? null;
			if ( ! is_int( $min ) || ! is_int( $percent ) || $min <= $previous_min || $percent < 0 || $percent > 100 ) {
				throw new \InvalidArgumentException( 'Fasce di sconto non valide: servono soglie crescenti e percentuali tra 0 e 100.' );
			}
			$previous_min = $min;
		}

		$this->tariffs   = $tariffs;
		$this->discounts = array_values( $tiers );
	}

	public static function default_config(): array {
		return array(
			'tariffs_cents' => array(
				'lt1m'   => 9000,
				'1m_3m'  => 15000,
				'3m_5m'  => 40000,
				'gt5m'   => 85000,
			),
			'discounts'     => array(
				array( 'min_products' => 5, 'percent' => 30 ),
				array( 'min_products' => 10, 'percent' => 40 ),
				array( 'min_products' => 20, 'percent' => 50 ),
			),
		);
	}

	public function discount_percent( int $total_products ): int {
		$percent = 0;
		foreach ( $this->discounts as $tier ) {
			if ( $total_products >= $tier['min_products'] ) {
				$percent = $tier['percent'];
			}
		}
		return $percent;
	}

	/**
	 * Totale teorico sull'intero numero di prodotti dell'azienda. Regolamento v1.0, artt. 10 e 12:
	 * sia la tariffa sia la fascia di sconto riguardano solo i prodotti a pagamento; il gratuito non conta.
	 */
	public function theoretical_cents( int $total_products, string $bracket, int $free_products = 0 ): int {
		$this->assert_counts( $total_products, $free_products );
		$tariff = $this->tariff( $bracket );

		$billable = max( 0, $total_products - $free_products );
		$discount = $this->discount_percent( $billable );

		return intdiv( $billable * $tariff * ( 100 - $discount ) + 50, 100 );
	}

	/**
	 * Importo dovuto a una nuova conferma di prodotti: mai negativo, il totale versato non scende mai.
	 *
	 * @return array<string,int|string|bool>
	 */
	public function quote(
		int $total_products,
		int $paid_so_far_cents,
		string $bracket,
		int $free_products = 0,
		bool $social_approved = false
	): array {
		$this->assert_counts( $total_products, $free_products );
		if ( $paid_so_far_cents < 0 ) {
			throw new \InvalidArgumentException( 'Il totale già versato non può essere negativo.' );
		}
		$this->tariff( $bracket );

		if ( $social_approved ) {
			$billable    = 0;
			$discount    = 0;
			$theoretical = 0;
		} else {
			$billable    = max( 0, $total_products - $free_products );
			$discount    = $this->discount_percent( $billable );
			$theoretical = $this->theoretical_cents( $total_products, $bracket, $free_products );
		}

		return array(
			'bracket'           => $bracket,
			'social_approved'   => $social_approved,
			'total_products'    => $total_products,
			'free_products'     => $free_products,
			'billable_products' => $billable,
			'discount_percent'  => $discount,
			'theoretical_cents' => $theoretical,
			'paid_before_cents' => $paid_so_far_cents,
			'charge_cents'      => max( 0, $theoretical - $paid_so_far_cents ),
			'paid_after_cents'  => max( $paid_so_far_cents, $theoretical ),
		);
	}

	private function tariff( string $bracket ): int {
		if ( ! isset( $this->tariffs[ $bracket ] ) ) {
			throw new \InvalidArgumentException( "Fascia di fatturato sconosciuta: {$bracket}." );
		}
		return $this->tariffs[ $bracket ];
	}

	private function assert_counts( int $total_products, int $free_products ): void {
		if ( $total_products < 0 || $free_products < 0 ) {
			throw new \InvalidArgumentException( 'Il numero di prodotti non può essere negativo.' );
		}
	}
}
