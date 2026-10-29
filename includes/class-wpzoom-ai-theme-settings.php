<?php
/**
 * Reads and writes the theme's Customizer settings through the WPZOOM framework's
 * `wpzoom_customizer_data` definition (sections → options → setting + control).
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Theme_Settings {

	/**
	 * Whether the active theme exposes WPZOOM Customizer data.
	 */
	public static function is_available(): bool {
		return ! empty( self::data() );
	}

	/**
	 * The raw Customizer definition: section id => [ title, options => [ id => [ setting, control ] ] ].
	 *
	 * @return array<string, array>
	 */
	public static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$data = apply_filters( 'wpzoom_customizer_data', array() );
			if ( ! is_array( $data ) ) {
				$data = array();
			}
		}
		return $data;
	}

	/**
	 * Every settable option, described for an AI, optionally filtered.
	 *
	 * @param array $args { section?: string, search?: string, include_values?: bool }
	 * @return array { sections: array, total: int, available_sections: array }
	 */
	public static function all( array $args = array() ): array {
		$section_filter = isset( $args['section'] ) ? sanitize_key( $args['section'] ) : '';
		$search         = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
		$include_values = ! isset( $args['include_values'] ) || (bool) $args['include_values'];

		$sections  = array();
		$available = array();
		$total     = 0;

		foreach ( self::data() as $section_id => $section ) {
			if ( empty( $section['options'] ) || ! is_array( $section['options'] ) ) {
				continue;
			}
			$title = self::text( $section['title'] ?? $section_id );
			$count = 0;
			$items = array();

			foreach ( $section['options'] as $id => $option ) {
				if ( empty( $option['setting'] ) || ! is_array( $option['setting'] ) ) {
					continue; // HTML headings and other control-only entries.
				}
				$count++;
				if ( $section_filter && $section_filter !== $section_id ) {
					continue;
				}
				$described = self::describe_option( (string) $id, (string) $section_id, $section, $option, $include_values );
				if ( $search ) {
					$haystack = strtolower( $id . ' ' . $described['label'] . ' ' . $described['description'] . ' ' . $title );
					if ( false === strpos( $haystack, $search ) ) {
						continue;
					}
				}
				$items[] = $described;
			}

			if ( $count ) {
				$available[] = array(
					'id'       => $section_id,
					'title'    => $title,
					'settings' => $count,
				);
			}
			if ( $items ) {
				$total     += count( $items );
				$sections[] = array(
					'id'       => $section_id,
					'title'    => $title,
					'settings' => $items,
				);
			}
		}

		return array(
			'sections'           => $sections,
			'total'              => $total,
			'available_sections' => $available,
		);
	}

	/**
	 * One option, described, or null when the theme has no such setting.
	 */
	public static function describe( string $id, bool $include_value = true ): ?array {
		foreach ( self::data() as $section_id => $section ) {
			if ( isset( $section['options'][ $id ]['setting'] ) && is_array( $section['options'][ $id ]['setting'] ) ) {
				return self::describe_option( $id, (string) $section_id, $section, $section['options'][ $id ], $include_value );
			}
		}
		return null;
	}

	/**
	 * Current stored value of a setting (theme mod or option).
	 *
	 * @return mixed
	 */
	public static function get_value( array $described ) {
		if ( 'option' === $described['storage'] ) {
			return get_option( $described['id'], $described['default'] );
		}
		return get_theme_mod( $described['id'], $described['default'] );
	}

	/**
	 * Validates, sanitizes and stores several settings at once. All ids are checked
	 * before anything is written, so an unknown id changes nothing.
	 *
	 * @param array<string, mixed> $settings id => new value
	 * @return array|WP_Error { updated: array, preview_url: string }
	 */
	public static function update( array $settings ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'wpzoom_no_theme_settings', __( 'The active theme does not expose WPZOOM theme settings.', 'wpzoom-ai-connect' ) );
		}

		$plan    = array();
		$unknown = array();
		foreach ( $settings as $id => $value ) {
			$described = self::describe( (string) $id );
			if ( ! $described ) {
				$unknown[ $id ] = self::suggest( (string) $id );
				continue;
			}
			$clean = self::coerce( $described, $value );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$plan[] = array( $described, $clean );
		}

		if ( $unknown ) {
			$lines = array();
			foreach ( $unknown as $id => $suggestions ) {
				$lines[] = $suggestions ? sprintf( '"%s" (did you mean: %s)', $id, implode( ', ', $suggestions ) ) : sprintf( '"%s"', $id );
			}
			return new WP_Error(
				'wpzoom_unknown_setting',
				sprintf(
					/* translators: %s: list of setting ids */
					__( 'Unknown theme setting(s): %s. Nothing was changed. Use wpzoom/list-theme-settings to see the available ids.', 'wpzoom-ai-connect' ),
					implode( '; ', $lines )
				),
				array( 'unknown' => $unknown )
			);
		}

		$updated = array();
		foreach ( $plan as list( $described, $clean ) ) {
			$before = self::get_value( $described );
			if ( 'option' === $described['storage'] ) {
				update_option( $described['id'], $clean );
			} else {
				set_theme_mod( $described['id'], $clean );
			}
			$updated[] = array(
				'id'      => $described['id'],
				'label'   => $described['label'],
				'section' => $described['section_title'],
				'before'  => $before,
				'after'   => self::get_value( $described ),
			);
		}

		return array(
			'updated'     => $updated,
			'preview_url' => home_url( '/' ),
		);
	}

	/**
	 * Settable ids that look like the given one, for error messages.
	 *
	 * @return string[]
	 */
	public static function suggest( string $id, int $max = 3 ): array {
		$scores = array();
		foreach ( self::data() as $section ) {
			foreach ( (array) ( $section['options'] ?? array() ) as $candidate => $option ) {
				if ( empty( $option['setting'] ) ) {
					continue;
				}
				$candidate = (string) $candidate;
				similar_text( strtolower( $id ), strtolower( $candidate ), $percent );
				if ( $percent > 45 || false !== strpos( $candidate, $id ) || false !== strpos( $id, $candidate ) ) {
					$scores[ $candidate ] = $percent;
				}
			}
		}
		arsort( $scores );
		return array_slice( array_keys( $scores ), 0, $max );
	}

	/**
	 * Builds the AI-facing description of one option.
	 */
	private static function describe_option( string $id, string $section_id, array $section, array $option, bool $include_value ): array {
		$setting = $option['setting'];
		$control = isset( $option['control'] ) && is_array( $option['control'] ) ? $option['control'] : array();
		$ctype   = (string) ( $control['control_type'] ?? '' );
		$type    = (string) ( $control['type'] ?? '' );
		$attrs   = isset( $control['input_attrs'] ) && is_array( $control['input_attrs'] ) ? $control['input_attrs'] : array();

		$kind    = 'text';
		$choices = null;

		if ( 'WPZOOM_Customize_Palette_Control' === $ctype ) {
			$kind    = 'choice';
			$choices = self::palette_choices();
		} elseif ( false !== stripos( $ctype, 'Gradient' ) ) {
			$kind = 'gradient';
		} elseif ( false !== stripos( $ctype, 'Color' ) || 'color' === $type ) {
			$kind = 'color';
		} elseif ( false !== stripos( $ctype, 'Checkbox' ) || 'checkbox' === $type ) {
			$kind = 'checkbox';
		} elseif ( false !== stripos( $ctype, 'Radio' ) || false !== stripos( $ctype, 'Select' ) || in_array( $type, array( 'radio', 'select' ), true ) ) {
			$kind    = 'choice';
			$choices = self::choices( $control['choices'] ?? array() );
		} elseif ( false !== stripos( $ctype, 'Range' ) || in_array( $type, array( 'range', 'number' ), true ) ) {
			$kind = 'number';
		} elseif ( 'typography' === $type ) {
			$kind = 'typography';
		} elseif ( false !== stripos( $ctype, 'Image' ) || false !== stripos( $ctype, 'Media' ) || in_array( $type, array( 'image', 'media' ), true ) ) {
			$kind = 'image';
		} elseif ( false !== stripos( $ctype, 'Editor' ) || 'copyright-wp-editor' === $type || 'textarea' === $type ) {
			$kind = 'html';
		}

		$described = array(
			'id'            => $id,
			'label'         => self::text( $control['label'] ?? $id ),
			'description'   => self::text( $control['description'] ?? '' ),
			'section'       => $section_id,
			'section_title' => self::text( $section['title'] ?? $section_id ),
			'type'          => $kind,
			'storage'       => ( isset( $setting['type'] ) && 'option' === $setting['type'] ) ? 'option' : 'theme_mod',
			'default'       => $setting['default'] ?? '',
		);
		if ( null !== $choices ) {
			$described['choices'] = $choices;
		}
		if ( 'number' === $kind ) {
			foreach ( array( 'min', 'max', 'step' ) as $key ) {
				if ( isset( $attrs[ $key ] ) && is_numeric( $attrs[ $key ] ) ) {
					$described[ $key ] = $attrs[ $key ] + 0;
				}
			}
		}
		if ( 'checkbox' === $kind ) {
			$described['description'] = trim( $described['description'] . ' ' . __( 'Send true or false.', 'wpzoom-ai-connect' ) );
		}
		if ( 'color' === $kind ) {
			$described['description'] = trim( $described['description'] . ' ' . __( 'Send a hex color like #1e73be, or an empty string to reset.', 'wpzoom-ai-connect' ) );
		}
		if ( $include_value ) {
			$described['value'] = self::get_value( $described );
		}
		return $described;
	}

	/**
	 * Turns an AI-supplied value into what the theme stores, or a WP_Error.
	 *
	 * @param mixed $value
	 * @return mixed|WP_Error
	 */
	private static function coerce( array $described, $value ) {
		$id = $described['id'];

		switch ( $described['type'] ) {
			case 'checkbox':
				if ( is_string( $value ) ) {
					$lower = strtolower( trim( $value ) );
					if ( in_array( $lower, array( 'true', '1', 'yes', 'on', 'block' ), true ) ) {
						$value = true;
					} elseif ( in_array( $lower, array( 'false', '0', 'no', 'off', 'none', '' ), true ) ) {
						$value = false;
					}
				}
				if ( ! is_bool( $value ) ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" is a checkbox: send true or false.', $id ) );
				}
				$default = $described['default'];
				if ( in_array( $default, array( 'block', 'none' ), true ) ) {
					return $value ? 'block' : 'none';
				}
				if ( in_array( $default, array( 'on', 'off' ), true ) ) {
					return $value ? 'on' : 'off';
				}
				return $value;

			case 'choice':
				$keys = array_column( $described['choices'], 'value' );
				if ( is_string( $value ) || is_numeric( $value ) ) {
					$value = (string) $value;
					if ( in_array( $value, $keys, true ) ) {
						return $value;
					}
					foreach ( $described['choices'] as $choice ) { // Accept the label too.
						if ( 0 === strcasecmp( $choice['label'], $value ) ) {
							return $choice['value'];
						}
					}
				}
				return new WP_Error(
					'wpzoom_invalid_value',
					sprintf( '"%s" must be one of: %s.', $id, implode( ', ', $keys ) )
				);

			case 'color':
				if ( '' === $value || null === $value ) {
					return '';
				}
				$hex = is_string( $value ) ? sanitize_hex_color( trim( $value ) ) : null;
				if ( ! $hex ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" needs a hex color like #1e73be.', $id ) );
				}
				return $hex;

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" needs a number.', $id ) );
				}
				$number = $value + 0;
				if ( isset( $described['min'] ) && $number < $described['min'] ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" must be at least %s.', $id, $described['min'] ) );
				}
				if ( isset( $described['max'] ) && $number > $described['max'] ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" must be at most %s.', $id, $described['max'] ) );
				}
				return $number;

			case 'typography':
				if ( ! is_array( $value ) ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" is a typography setting: send an object shaped like its current value.', $id ) );
				}
				return $value;
		}

		// text, html, image, gradient: run the theme's own sanitizer when it is a plain callable.
		$callback = self::sanitize_callback( $id );
		if ( $callback && is_scalar( $value ) ) {
			try {
				return call_user_func( $callback, $value );
			} catch ( Throwable $e ) {
				return is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}
		return is_string( $value ) ? wp_kses_post( $value ) : $value;
	}

	/**
	 * @return callable|null
	 */
	private static function sanitize_callback( string $id ) {
		foreach ( self::data() as $section ) {
			if ( isset( $section['options'][ $id ]['setting']['sanitize_callback'] ) ) {
				$callback = $section['options'][ $id ]['setting']['sanitize_callback'];
				return is_callable( $callback ) ? $callback : null;
			}
		}
		return null;
	}

	/**
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function choices( $choices ): array {
		$out = array();
		foreach ( (array) $choices as $value => $label ) {
			if ( is_array( $label ) ) {
				$label = $label['label'] ?? $label['title'] ?? $label['name'] ?? reset( $label );
			}
			$label = self::text( is_scalar( $label ) ? (string) $label : (string) $value );
			if ( '' === $label || preg_match( '#^(https?:)?//#i', $label ) || preg_match( '/\\.(png|jpe?g|svg|gif|webp)$/i', $label ) ) {
				$label = self::humanize( (string) $value );
			}
			$out[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}
		return $out;
	}

	/**
	 * "wpz_menu_normal" => "Menu normal".
	 */
	private static function humanize( string $value ): string {
		$words = preg_replace( '/^(wpz_|wpzoom_|inspiro_)/', '', $value );
		$words = trim( preg_replace( '/[_\\-]+/', ' ', $words ) );
		return ucfirst( $words );
	}

	/**
	 * Color palettes the theme ships, as choices.
	 *
	 * @return array<int, array{value: string, label: string, colors?: array}>
	 */
	public static function palette_choices(): array {
		if ( ! function_exists( 'wpzoom_get_color_palettes' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) wpzoom_get_color_palettes() as $palette_id => $palette ) {
			$out[] = array(
				'value'  => (string) $palette_id,
				'label'  => self::text( $palette['label'] ?? $palette_id ),
				'colors' => isset( $palette['colors'] ) && is_array( $palette['colors'] ) ? array_values( $palette['colors'] ) : array(),
			);
		}
		return $out;
	}

	private static function text( $value ): string {
		return trim( wp_strip_all_tags( html_entity_decode( (string) $value ) ) );
	}
}
