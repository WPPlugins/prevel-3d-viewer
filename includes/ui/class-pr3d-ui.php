<?php
/**
 * Prevel UI kit 2.0: server-side components.
 *
 * Every method returns escaped HTML. Callers echo the result through wp_kses_post()
 * or the allowed-html list from self::allowed_html().
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Component renderer.
 */
final class PR3D_UI {

	/**
	 * Button or link styled as a button.
	 *
	 * @param array $args {
	 *     Button settings.
	 *
	 *     @type string $text     Visible label (required).
	 *     @type string $variant  primary | secondary | dark | danger.
	 *     @type string $url      When set, renders <a>.
	 *     @type string $type     button | submit (ignored for links).
	 *     @type string $name     Name attribute.
	 *     @type string $value    Value attribute.
	 *     @type array  $attrs    Extra attributes (data-*, aria-*, id).
	 *     @type bool   $disabled Disabled state.
	 * }
	 * @return string
	 */
	public static function button( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'text'     => '',
				'variant'  => 'primary',
				'url'      => '',
				'type'     => 'button',
				'name'     => '',
				'value'    => '',
				'attrs'    => array(),
				'disabled' => false,
			)
		);

		$variant = in_array( $args['variant'], array( 'primary', 'secondary', 'dark', 'danger' ), true ) ? $args['variant'] : 'primary';
		$attrs   = (array) $args['attrs'];
		$class   = 'pr3d-btn pr3d-btn--' . $variant;

		if ( '' !== $args['url'] ) {
			$attrs['href']  = $args['url'];
			$attrs['class'] = $class;
			if ( $args['disabled'] ) {
				$attrs['aria-disabled'] = 'true';
			}
			return '<a' . self::attrs( $attrs ) . '>' . esc_html( $args['text'] ) . '</a>';
		}

		$attrs['type']  = 'submit' === $args['type'] ? 'submit' : 'button';
		$attrs['class'] = $class;
		if ( '' !== $args['name'] ) {
			$attrs['name'] = $args['name'];
		}
		if ( '' !== $args['value'] ) {
			$attrs['value'] = $args['value'];
		}
		if ( $args['disabled'] ) {
			$attrs['disabled'] = 'disabled';
		}
		return '<button' . self::attrs( $attrs ) . '>' . esc_html( $args['text'] ) . '</button>';
	}

	/**
	 * Status badge.
	 *
	 * @param string $text  Label.
	 * @param string $state neutral | ok | warning | danger.
	 * @return string
	 */
	public static function badge( $text, $state = 'neutral' ) {
		$state = in_array( $state, array( 'neutral', 'ok', 'warning', 'danger' ), true ) ? $state : 'neutral';
		return '<span class="pr3d-badge pr3d-badge--' . esc_attr( $state ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Inline notice for our own pages (WordPress admin notices stay untouched).
	 *
	 * @param string $text  Message.
	 * @param string $state info | ok | warning | danger.
	 * @return string
	 */
	public static function notice( $text, $state = 'info' ) {
		$state = in_array( $state, array( 'info', 'ok', 'warning', 'danger' ), true ) ? $state : 'info';
		$role  = 'danger' === $state ? 'alert' : 'status';
		return '<div class="pr3d-notice pr3d-notice--' . esc_attr( $state ) . '" role="' . esc_attr( $role ) . '"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Card. $body and $foot must already be escaped HTML.
	 *
	 * @param array $args title, desc, actions (escaped HTML), body (escaped HTML), foot (escaped HTML), id.
	 * @return string
	 */
	public static function card( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'title'   => '',
				'desc'    => '',
				'actions' => '',
				'body'    => '',
				'foot'    => '',
				'id'      => '',
			)
		);

		$html = '<section class="pr3d-card"' . ( '' !== $args['id'] ? ' id="' . esc_attr( $args['id'] ) . '"' : '' ) . '>';
		if ( '' !== $args['title'] ) {
			$html .= '<header class="pr3d-card__head"><div><h2 class="pr3d-card__title">' . esc_html( $args['title'] ) . '</h2>';
			if ( '' !== $args['desc'] ) {
				$html .= '<p class="pr3d-card__desc">' . esc_html( $args['desc'] ) . '</p>';
			}
			$html .= '</div>' . $args['actions'] . '</header>';
		}
		$html .= '<div class="pr3d-card__body">' . $args['body'] . '</div>';
		if ( '' !== $args['foot'] ) {
			$html .= '<footer class="pr3d-card__foot">' . $args['foot'] . '</footer>';
		}
		return $html . '</section>';
	}

	/**
	 * Key figure.
	 *
	 * @param string $label Label.
	 * @param string $value Already formatted value (number_format_i18n, wc_price stripped).
	 * @param string $note  Optional note.
	 * @return string
	 */
	public static function stat( $label, $value, $note = '' ) {
		$html  = '<div class="pr3d-card pr3d-stat"><div class="pr3d-stat__label">' . esc_html( $label ) . '</div>';
		$html .= '<div class="pr3d-stat__value">' . esc_html( $value ) . '</div>';
		if ( '' !== $note ) {
			$html .= '<div class="pr3d-stat__note">' . esc_html( $note ) . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Settings row: label + control + help.
	 *
	 * @param string $label   Label text.
	 * @param string $control Escaped control HTML.
	 * @param string $help    Help text.
	 * @param string $control_id Id of the control for the label.
	 * @return string
	 */
	public static function field( $label, $control, $help = '', $control_id = '' ) {
		$html  = '<div class="pr3d-field"><div>';
		$html .= '' !== $control_id
			? '<label class="pr3d-field__label" for="' . esc_attr( $control_id ) . '">' . esc_html( $label ) . '</label>'
			: '<span class="pr3d-field__label">' . esc_html( $label ) . '</span>';
		$html .= '</div><div>' . $control;
		if ( '' !== $help ) {
			$html .= '<p class="pr3d-field__help">' . esc_html( $help ) . '</p>';
		}
		return $html . '</div></div>';
	}

	/**
	 * Toggle switch backed by a real checkbox.
	 *
	 * @param string $name    Input name.
	 * @param bool   $checked State.
	 * @param string $label   Visible label next to the switch.
	 * @param string $id      Input id.
	 * @param string $value   Submitted value (for checkbox groups such as name[]).
	 * @return string
	 */
	public static function toggle( $name, $checked, $label, $id = '', $value = '1' ) {
		$id = '' !== $id ? $id : sanitize_html_class( $name );
		return '<label class="pr3d-toggle" for="' . esc_attr( $id ) . '">'
			. '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '>'
			. '<span class="pr3d-toggle__track" aria-hidden="true"></span>'
			. '<span>' . esc_html( $label ) . '</span></label>';
	}

	/**
	 * Text input.
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 * @param array  $attrs Extra attributes (id, type, placeholder, min, max).
	 * @return string
	 */
	public static function input( $name, $value, array $attrs = array() ) {
		$attrs = array_merge(
			array(
				'type'  => 'text',
				'id'    => sanitize_html_class( $name ),
				'class' => 'pr3d-input',
			),
			$attrs,
			array(
				'name'  => $name,
				'value' => (string) $value,
			)
		);
		return '<input' . self::attrs( $attrs ) . '>';
	}

	/**
	 * Select.
	 *
	 * @param string $name     Name.
	 * @param array  $options  value => label.
	 * @param string $selected Selected value.
	 * @param string $id       Id.
	 * @return string
	 */
	public static function select( $name, array $options, $selected, $id = '' ) {
		$id   = '' !== $id ? $id : sanitize_html_class( $name );
		$html = '<select class="pr3d-input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Data table.
	 *
	 * @param array $columns key => label. Keys ending in ":num" are right aligned; rows use the key without ":num".
	 * @param array $rows    List of key => plain text.
	 * @return string
	 */
	public static function table( array $columns, array $rows ) {
		$html = '<div class="pr3d-table-wrap"><table class="pr3d-table"><thead><tr>';
		foreach ( $columns as $key => $label ) {
			$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $columns as $key => $label ) {
				$is_num = ( substr( (string) $key, -4 ) === ':num' );
				$field  = $is_num ? substr( (string) $key, 0, -4 ) : (string) $key;
				$value  = isset( $row[ $field ] ) ? $row[ $field ] : ( isset( $row[ $key ] ) ? $row[ $key ] : '' );
				$html  .= '<td' . ( $is_num ? ' class="pr3d-num"' : '' ) . '>' . esc_html( (string) $value ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * Empty state with one action.
	 *
	 * @param string $title  Title.
	 * @param string $text   Explanation.
	 * @param string $action Escaped button HTML.
	 * @return string
	 */
	public static function empty_state( $title, $text, $action = '' ) {
		return '<div class="pr3d-empty"><h3 class="pr3d-empty__title">' . esc_html( $title ) . '</h3>'
			. '<p class="pr3d-empty__text">' . esc_html( $text ) . '</p>' . $action . '</div>';
	}

	/**
	 * Allowed HTML for wp_kses() when echoing component output.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array(
			'class'         => true,
			'id'            => true,
			'role'          => true,
			'aria-hidden'   => true,
			'aria-current'  => true,
			'aria-disabled' => true,
			'aria-label'    => true,
			'data-*'        => true,
			'hidden'        => true,
			'title'         => true,
		);
		return array(
			'a'        => array_merge(
				$common,
				array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				)
			),
			'button'   => array_merge(
				$common,
				array(
					'type'     => true,
					'name'     => true,
					'value'    => true,
					'disabled' => true,
				)
			),
			'span'     => $common,
			'div'      => $common,
			'p'        => $common,
			'h2'       => $common,
			'h3'       => $common,
			'section'  => $common,
			'header'   => $common,
			'footer'   => $common,
			'label'    => array_merge( $common, array( 'for' => true ) ),
			'input'    => array_merge(
				$common,
				array(
					'type'        => true,
					'name'        => true,
					'value'       => true,
					'checked'     => true,
					'placeholder' => true,
					'min'         => true,
					'max'         => true,
					'step'        => true,
					'required'    => true,
					'pattern'     => true,
					'maxlength'   => true,
					'accept'      => true,
					'readonly'    => true,
				)
			),
			'form'     => array_merge(
				$common,
				array(
					'method'  => true,
					'action'  => true,
					'enctype' => true,
				)
			),
			'select'   => array_merge( $common, array( 'name' => true ) ),
			'option'   => array(
				'value'    => true,
				'selected' => true,
			),
			'textarea' => array_merge(
				$common,
				array(
					'name'     => true,
					'readonly' => true,
					'rows'     => true,
				)
			),
			'table'    => $common,
			'thead'    => $common,
			'tbody'    => $common,
			'tr'       => $common,
			'th'       => array_merge( $common, array( 'scope' => true ) ),
			'td'       => $common,
			'strong'   => $common,
			'em'       => $common,
			'small'    => $common,
			'br'       => array(),
			'code'     => $common,
			'ul'       => $common,
			'ol'       => $common,
			'li'       => $common,
			'fieldset' => $common,
			'legend'   => $common,
			'img'      => array_merge(
				$common,
				array(
					'src'     => true,
					'alt'     => true,
					'width'   => true,
					'height'  => true,
					'loading' => true,
				)
			),
		);
	}

	/**
	 * Build an escaped attribute string.
	 *
	 * @param array $attrs name => value.
	 * @return string
	 */
	private static function attrs( array $attrs ) {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9_\-:]/i', '', (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$out .= ' ' . $name . '="' . ( 'href' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value ) ) . '"';
		}
		return $out;
	}
}
