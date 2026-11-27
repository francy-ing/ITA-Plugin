<?php
declare(strict_types=1);

namespace ITA_Entries;

/**
 * Legge un elenco di categorie in testo semplice, come quello che arriva da ITA:
 *   "21. Formaggi [animale]"   categoria (numerata)
 *   "• Formaggi freschi"       sottocategoria (anche con "-" o "*")
 * In fondo alla riga il vincolo di provenienza (regolamento art. 4): [animale], [vegetale],
 * [verifica-animale], [verifica-vegetale]; [vincoli] delle versioni precedenti vale [animale].
 * Su una categoria vale per tutte le sue sottocategorie che non ne hanno uno proprio. Righe vuote e "#" ignorate.
 * Nessuna dipendenza da WordPress.
 */
final class CategoryList {

	/** Segni ammessi in fondo alla riga e tipo di vincolo corrispondente. */
	public const MARKERS = array(
		'animale'          => 'animal',
		'vegetale'         => 'plant',
		'verifica-animale' => 'check_animal',
		'verifica-vegetale' => 'check_plant',
		'vincoli'          => 'animal',
	);

	/**
	 * @return array{categories:list<array{name:string,constraint:string,children:list<array{name:string,constraint:string}>}>,errors:list<string>}
	 */
	public static function parse( string $text ): array {
		$categories = array();
		$errors     = array();
		$current    = -1;
		foreach ( preg_split( '/\R/u', $text ) as $number => $raw ) {
			$line = trim( (string) $raw );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$constraint = '';
			if ( preg_match( '/\s*\[([a-z-]+)\]\s*$/iu', $line, $tag ) && isset( self::MARKERS[ mb_strtolower( $tag[1] ) ] ) ) {
				$constraint = self::MARKERS[ mb_strtolower( $tag[1] ) ];
				$line       = trim( (string) preg_replace( '/\s*\[[a-z-]+\]\s*$/iu', '', $line ) );
			}
			if ( preg_match( '/^\d+\s*[.)]\s*(.+)$/u', $line, $m ) ) {
				$categories[] = array( 'name' => self::clean( $m[1] ), 'constraint' => $constraint, 'children' => array() );
				$current      = count( $categories ) - 1;
				continue;
			}
			if ( preg_match( '/^(?:•|-|\*|–)\s*(.+)$/u', $line, $m ) ) {
				if ( $current < 0 ) {
					$errors[] = sprintf( 'Riga %d: sottocategoria senza categoria.', $number + 1 );
					continue;
				}
				$categories[ $current ]['children'][] = array( 'name' => self::clean( $m[1] ), 'constraint' => $constraint );
				continue;
			}
			$errors[] = sprintf( 'Riga %d non riconosciuta: "%s".', $number + 1, $line );
		}
		return array( 'categories' => $categories, 'errors' => $errors );
	}

	/** Spazi multipli ridotti, apostrofi tipografici resi semplici (così "d’acqua" e "d'acqua" coincidono). */
	public static function clean( string $name ): string {
		$name = str_replace( array( '’', '‘' ), "'", $name );
		return trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
	}

	/** Confronto dei nomi senza maiuscole/minuscole e apostrofi diversi. */
	public static function same( string $a, string $b ): bool {
		return mb_strtolower( self::clean( $a ) ) === mb_strtolower( self::clean( $b ) );
	}
}
