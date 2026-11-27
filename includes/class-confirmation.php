<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Calcolo di una conferma di prodotti: chi è gratuito e quanto si paga. Nessuna dipendenza da WordPress.
 *
 * Regole (capitoli 5.6 e 5.7 del documento di progettazione):
 * - un prodotto gratuito per azienda, il primo confermato, solo se la conferma avviene entro la data
 *   della gratuità (31 agosto 2027); dal giorno dopo si paga tutto, compreso il primo prodotto;
 * - il gratuito conta sempre nel totale dei prodotti, quindi anche per la fascia di sconto;
 * - Social Approved: nessun pagamento e nessun prodotto gratuito da assegnare;
 * - importo dovuto = max(0, teorico sul nuovo totale − già versato), mai rimborsi (Pricing::quote).
 */
final class Confirmation {

	/**
	 * @param int    $confirmed_products prodotti dell'azienda già confermati (tutti tranne le bozze)
	 * @param bool   $free_granted       l'azienda ha già un prodotto gratuito assegnato
	 * @param int    $new_products       prodotti che si stanno confermando ora
	 * @param bool   $free_open          la data della gratuità non è ancora passata
	 * @return array<string,int|string|bool> il preventivo di Pricing::quote più 'grant_free'
	 */
	public static function plan(
		Pricing $pricing,
		int $confirmed_products,
		bool $free_granted,
		int $new_products,
		int $paid_so_far_cents,
		string $bracket,
		bool $social_approved,
		bool $free_open
	): array {
		if ( $new_products < 1 ) {
			throw new \InvalidArgumentException( 'Nessun prodotto da confermare.' );
		}
		if ( $confirmed_products < 0 ) {
			throw new \InvalidArgumentException( 'Il numero di prodotti confermati non può essere negativo.' );
		}

		$grant_free = ! $social_approved && ! $free_granted && $free_open;
		$free       = ( $free_granted || $grant_free ) ? 1 : 0;

		$quote               = $pricing->quote( $confirmed_products + $new_products, $paid_so_far_cents, $bracket, $free, $social_approved );
		$quote['grant_free'] = $grant_free;
		$quote['new_products'] = $new_products;
		return $quote;
	}
}
