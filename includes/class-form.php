<?php
declare(strict_types=1);

namespace ITA_Entries;

/** Piccoli generatori di campi HTML, tutti con le stesse classi condivise. */
final class Form {

	/** @param array<string,string> $attrs attributi extra sul contenitore, es. data-ita-only="IT" */
	public static function row( string $name, string $label, string $control, array $errors, string $hint = '', bool $required = false, array $attrs = array() ): string {
		$has_error = isset( $errors[ $name ] );
		$extra     = '';
		foreach ( $attrs as $attr => $attr_value ) {
			$extra .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"';
		}
		$html  = '<div class="ita-field' . ( $has_error ? ' ita-field-error' : '' ) . '" id="ita-row-' . esc_attr( $name ) . '"' . $extra . '>';
		$html .= '<label for="ita-' . esc_attr( $name ) . '" id="ita-label-' . esc_attr( $name ) . '">' . esc_html( $label );
		$html     .= $required ? ' <span aria-hidden="true">*</span>' : '';
		$html     .= '</label>' . $control;
		if ( '' !== $hint ) {
			$html .= '<p class="ita-hint">' . esc_html( $hint ) . '</p>';
		}
		if ( $has_error ) {
			$html .= '<p class="ita-error" role="alert">' . esc_html( Messages::error( (string) $errors[ $name ] ) ) . '</p>';
		}
		return $html . '</div>';
	}

	public static function text( string $name, array $values, array $errors, array $opts = array() ): string {
		$type     = $opts['type'] ?? 'text';
		$value    = 'password' === $type ? '' : (string) ( $values[ $name ] ?? '' );
		$required = ! empty( $opts['required'] );
		$control  = sprintf(
			'<input type="%s" id="ita-%s" name="%s" value="%s"%s%s%s>',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $name ),
			esc_attr( $value ),
			$required ? ' required' : '',
			isset( $opts['maxlength'] ) ? ' maxlength="' . (int) $opts['maxlength'] . '"' : '',
			isset( $opts['autocomplete'] ) ? ' autocomplete="' . esc_attr( $opts['autocomplete'] ) . '"' : ''
		);
		return self::row( $name, Messages::field_label( $name ), $control, $errors, $opts['hint'] ?? '', $required, $opts['attrs'] ?? array() );
	}

	/** Provincia/Stato: campo di testo che lo script trasforma in elenco quando il Paese ha le sue province. */
	public static function state( string $name, array $values, array $errors ): string {
		$value   = (string) ( $values[ $name ] ?? '' );
		$control = '<div class="ita-statebox" id="ita-statebox-' . esc_attr( $name ) . '" data-value="' . esc_attr( $value ) . '">'
			. '<input type="text" id="ita-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="80"></div>';
		return self::row( $name, Messages::field_label( $name ), $control, $errors );
	}

	public static function textarea( string $name, array $values, array $errors, array $opts = array() ): string {
		$control = sprintf(
			'<textarea id="ita-%s" name="%s" rows="%d">%s</textarea>',
			esc_attr( $name ),
			esc_attr( $name ),
			(int) ( $opts['rows'] ?? 4 ),
			esc_textarea( (string) ( $values[ $name ] ?? '' ) )
		);
		return self::row( $name, Messages::field_label( $name ), $control, $errors, $opts['hint'] ?? '', ! empty( $opts['required'] ) );
	}

	/**
	 * @param array<string,string>|array<string,array<string,string>> $options valore => etichetta, oppure gruppo => opzioni
	 */
	public static function select( string $name, array $options, array $values, array $errors, array $opts = array() ): string {
		$current = (string) ( $values[ $name ] ?? ( $opts['default'] ?? '' ) );
		$html    = '<select id="ita-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"' . ( ! empty( $opts['required'] ) ? ' required' : '' ) . '>';
		$html   .= '<option value="">' . esc_html__( 'Seleziona…', 'ita-entries' ) . '</option>';
		foreach ( $options as $value => $label ) {
			if ( is_array( $label ) ) {
				$html .= '<optgroup label="' . esc_attr( (string) $value ) . '">';
				foreach ( $label as $sub_value => $sub_label ) {
					$html .= self::option( (string) $sub_value, (string) $sub_label, $current );
				}
				$html .= '</optgroup>';
			} else {
				$html .= self::option( (string) $value, (string) $label, $current );
			}
		}
		$html .= '</select>';
		return self::row( $name, Messages::field_label( $name ), $html, $errors, $opts['hint'] ?? '', ! empty( $opts['required'] ) );
	}

	public static function yes_no( string $name, array $values, array $errors, string $hint = '' ): string {
		return self::select(
			$name,
			array(
				'yes' => Messages::yes_no_label( 'yes' ),
				'no'  => Messages::yes_no_label( 'no' ),
			),
			$values,
			$errors,
			array( 'hint' => $hint )
		);
	}

	/** @param bool $label_has_links se true l'etichetta può contenere link (già costruiti con esc_url), tutto il resto viene filtrato */
	public static function checkbox( string $name, string $label, array $values, array $errors, bool $default = false, bool $label_has_links = false ): string {
		$checked = ! empty( $values['__submitted'] ) ? ! empty( $values[ $name ] ) : $default;
		$label   = $label_has_links
			? wp_kses( $label, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) )
			: esc_html( $label );
		$html    = '<div class="ita-field ita-checkbox' . ( isset( $errors[ $name ] ) ? ' ita-field-error' : '' ) . '">';
		$html   .= '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . '> ' . $label . '</label>';
		if ( isset( $errors[ $name ] ) ) {
			$html .= '<p class="ita-error" role="alert">' . esc_html( Messages::error( (string) $errors[ $name ] ) ) . '</p>';
		}
		return $html . '</div>';
	}

	public static function button( string $label ): string {
		return '<button type="submit" class="fusion-button button-default button-flat button-medium">' . esc_html( $label ) . '</button>';
	}

	private static function option( string $value, string $label, string $current ): string {
		return '<option value="' . esc_attr( $value ) . '"' . ( $value === $current ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
	}
}
