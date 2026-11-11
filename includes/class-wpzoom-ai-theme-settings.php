<?php
/**
 * Reads and writes the theme's Customizer settings for an AI.
 *
 * Source of truth is the Customizer itself: a WP_Customize_Manager is bootstrapped, the theme (and core)
 * register their settings and controls, and every control with a setting the current user may edit becomes
 * an entry with id, label, section, type, choices, default and current value. That covers WPZOOM themes on
 * the WPZOOM framework (Inspiro Premium, Eclipse, Foodica PRO...), Inspiro Lite and in fact any theme.
 * When the WPZOOM framework's `wpzoom_customizer_data` definition is present it enriches the entries.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Theme_Settings {

	/** Settings never exposed: huge, dangerous or meaningless for an AI. */
	// Additional CSS (custom_css[<theme>]) is code, not a setting: it stays in the Customizer.
	const SKIP_SETTINGS = array( 'custom_css[', 'custom_css_post[', 'active_theme', 'nav_menus_created_posts', 'widgets', 'sidebars_widgets[', 'nav_menu[', 'nav_menu_item[', 'nav_menu_locations[' );

	/** Settings that hold code (header/footer scripts, ad codes, custom CSS or JS): never listed or written. */
	const CODE_ID = '/(^|[_\-\[])(code|codes|css|js|script|scripts)(\]?)$|[_\-]code[_\-]|custom_css|custom_js/';

	/** @var array<string, array>|null id => description (without the current value) */
	private static $catalog = null;

	/** @var array<string, array> section id => [ title, panel_title ] */
	private static $sections = array();

	public static function is_available(): bool {
		return count( self::catalog() ) > 0;
	}

	/* ---------- Customizer bootstrap ---------- */

	private static function manager(): WP_Customize_Manager {
		global $wp_customize;
		if ( $wp_customize instanceof WP_Customize_Manager ) {
			return $wp_customize;
		}
		if ( ! class_exists( 'WP_Customize_Manager' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		}
		$manager      = new WP_Customize_Manager();
		$wp_customize = $manager;
		// What core does on wp_loaded for the Customizer screen: core settings, then the theme's.
		set_error_handler( static function () { return true; }, E_WARNING | E_NOTICE | E_DEPRECATED ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		ob_start();
		try {
			$manager->register_controls();
			do_action( 'customize_register', $manager ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's hook, fired so the theme registers its Customizer controls.
		} catch ( Throwable $e ) {
			// A theme control that cannot be built outside the Customizer screen: continue with what registered.
		}
		ob_end_clean();
		restore_error_handler();
		return $manager;
	}

	/** The WPZOOM framework definition, when the theme has one: id => option definition. */
	private static function framework_options(): array {
		static $options = null;
		if ( null !== $options ) {
			return $options;
		}
		$options = array();
		foreach ( (array) apply_filters( 'wpzoom_customizer_data', array() ) as $section ) {
			foreach ( (array) ( $section['options'] ?? array() ) as $id => $option ) {
				if ( is_array( $option ) ) {
					$options[ (string) $id ] = $option;
				}
			}
		}
		return $options;
	}

	/**
	 * Every settable control, described, keyed by setting id.
	 *
	 * @return array<string, array>
	 */
	public static function catalog(): array {
		if ( null !== self::$catalog ) {
			return self::$catalog;
		}
		self::$catalog = array();
		$manager       = self::manager();
		$framework     = self::framework_options();

		foreach ( $manager->controls() as $control ) {
			$setting = $control->setting instanceof WP_Customize_Setting ? $control->setting : null;
			if ( ! $setting || ! $setting->check_capabilities() ) {
				continue;
			}
			$id = $setting->id;
			foreach ( self::SKIP_SETTINGS as $skip ) {
				if ( 0 === strpos( $id, $skip ) || $id === rtrim( $skip, '[' ) ) {
					continue 2;
				}
			}
			if ( preg_match( self::CODE_ID, $id ) || $control instanceof WP_Customize_Code_Editor_Control || 'code_editor' === $control->type ) {
				continue;
			}
			if ( isset( self::$catalog[ $id ] ) || in_array( $control->type, array( 'hidden' ), true ) ) {
				continue;
			}
			$described = self::describe_control( $control, $setting, $framework[ $id ] ?? null, $manager );
			if ( $described ) {
				self::$catalog[ $id ] = $described;
			}
		}

		// WPZOOM framework themes register their Customizer controls only on the Customizer screen; their
		// definition array is available everywhere, so anything the manager did not show comes from it.
		foreach ( (array) apply_filters( 'wpzoom_customizer_data', array() ) as $section_id => $section ) {
			foreach ( (array) ( $section['options'] ?? array() ) as $id => $option ) {
				$id = (string) $id;
				if ( isset( self::$catalog[ $id ] ) || empty( $option['setting'] ) || ! is_array( $option['setting'] ) ) {
					continue;
				}
				if ( ! current_user_can( $option['setting']['capability'] ?? 'edit_theme_options' ) ) {
					continue;
				}
				self::$catalog[ $id ] = self::describe_framework_option( $id, (string) $section_id, (array) $section, (array) $option );
			}
		}
		return self::$catalog;
	}

	/** Describes an option from the WPZOOM framework's definition array (no control object available). */
	private static function describe_framework_option( string $id, string $section_id, array $section, array $option ): array {
		$setting = $option['setting'];
		$control = isset( $option['control'] ) && is_array( $option['control'] ) ? $option['control'] : array();
		$ctype   = (string) ( $control['control_type'] ?? '' );
		$type    = (string) ( $control['type'] ?? '' );
		$attrs   = isset( $control['input_attrs'] ) && is_array( $control['input_attrs'] ) ? $control['input_attrs'] : array();
		$hay     = strtolower( $ctype . ' ' . $type );
		$choices = null;

		if ( false !== strpos( $hay, 'palette' ) ) {
			$kind    = 'choice';
			$choices = self::palette_choices();
		} elseif ( false !== strpos( $hay, 'gradient' ) ) {
			$kind = 'gradient';
		} elseif ( false !== strpos( $hay, 'color' ) ) {
			$kind = 'color';
		} elseif ( false !== strpos( $hay, 'checkbox' ) || false !== strpos( $hay, 'toggle' ) ) {
			$kind = 'checkbox';
		} elseif ( false !== strpos( $hay, 'radio' ) || false !== strpos( $hay, 'select' ) ) {
			$kind    = 'choice';
			$choices = self::choices( $control['choices'] ?? array() );
		} elseif ( false !== strpos( $hay, 'range' ) || in_array( $type, array( 'range', 'number' ), true ) ) {
			$kind = 'number';
		} elseif ( 'typography' === $type ) {
			$kind = 'typography';
		} elseif ( false !== strpos( $hay, 'image' ) || false !== strpos( $hay, 'media' ) ) {
			$kind = 'image';
		} elseif ( false !== strpos( $hay, 'editor' ) || 'textarea' === $type ) {
			$kind = 'html';
		} else {
			$kind = 'text';
		}

		$described = array(
			'id'            => $id,
			'label'         => self::text( $control['label'] ?? '' ) ?: self::humanize( $id ),
			'description'   => self::text( $control['description'] ?? '' ),
			'section'       => $section_id,
			'section_title' => self::text( $section['title'] ?? $section_id ),
			'type'          => $kind,
			'storage'       => ( isset( $setting['type'] ) && 'option' === $setting['type'] ) ? 'option' : 'theme_mod',
			'default'       => $setting['default'] ?? '',
			'sanitize'      => isset( $setting['sanitize_callback'] ) && is_callable( $setting['sanitize_callback'] ) ? $setting['sanitize_callback'] : null,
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
		return $described;
	}

	private static function section_info( WP_Customize_Manager $manager, string $section_id ): array {
		if ( isset( self::$sections[ $section_id ] ) ) {
			return self::$sections[ $section_id ];
		}
		$section = $manager->get_section( $section_id );
		$title   = $section ? self::text( $section->title ) : self::text( $section_id );
		$panel   = $section && $section->panel ? $manager->get_panel( $section->panel ) : null;
		self::$sections[ $section_id ] = array(
			'title' => $title,
			'panel' => $panel ? self::text( $panel->title ) : '',
		);
		return self::$sections[ $section_id ];
	}

	private static function kind_from_control( WP_Customize_Control $control, ?array $framework = null ): array {
		$class   = get_class( $control );
		$type    = (string) $control->type;
		$fw_type = (string) ( $framework['control']['control_type'] ?? '' ) . ' ' . (string) ( $framework['control']['type'] ?? '' );
		$hay     = strtolower( $class . ' ' . $type . ' ' . $fw_type );
		$choices = null;

		if ( false !== strpos( $hay, 'palette' ) && function_exists( 'wpzoom_get_color_palettes' ) ) {
			$kind    = 'choice';
			$choices = self::palette_choices();
		} elseif ( false !== strpos( $hay, 'gradient' ) ) {
			$kind = 'gradient';
		} elseif ( false !== strpos( $hay, 'color' ) ) {
			$kind = 'color';
		} elseif ( false !== strpos( $hay, 'typography' ) || false !== strpos( $hay, 'font' ) && is_array( $control->choices ) && ! $control->choices ) {
			$kind = 'typography';
		} elseif ( false !== strpos( $hay, 'checkbox' ) || false !== strpos( $hay, 'toggle' ) || false !== strpos( $hay, 'switch' ) ) {
			$kind = 'checkbox';
		} elseif ( 'dropdown-pages' === $type ) {
			$kind    = 'choice';
			$choices = array();
			foreach ( get_pages( array( 'number' => 200 ) ) as $page ) {
				$choices[] = array( 'value' => (string) $page->ID, 'label' => $page->post_title );
			}
		} elseif ( ! empty( $control->choices ) && is_array( $control->choices ) ) {
			$kind    = 'choice';
			$choices = self::choices( $control->choices );
		} elseif ( false !== strpos( $hay, 'radio' ) || false !== strpos( $hay, 'select' ) ) {
			$kind    = 'choice';
			$choices = self::choices( (array) ( $framework['control']['choices'] ?? array() ) );
		} elseif ( false !== strpos( $hay, 'range' ) || false !== strpos( $hay, 'slider' ) || in_array( $type, array( 'number', 'range' ), true ) ) {
			$kind = 'number';
		} elseif ( false !== strpos( $hay, 'image' ) || false !== strpos( $hay, 'media' ) || false !== strpos( $hay, 'upload' ) || false !== strpos( $hay, 'cropped' ) ) {
			$kind = 'image';
		} elseif ( false !== strpos( $hay, 'editor' ) || 'textarea' === $type ) {
			$kind = 'html';
		} elseif ( in_array( $type, array( 'url', 'email', 'text' ), true ) ) {
			$kind = 'text';
		} else {
			$kind = 'text';
		}
		return array( $kind, $choices );
	}

	private static function describe_control( WP_Customize_Control $control, WP_Customize_Setting $setting, ?array $framework, WP_Customize_Manager $manager ): ?array {
		list( $kind, $choices ) = self::kind_from_control( $control, $framework );
		$section   = self::section_info( $manager, (string) $control->section );
		$label     = self::text( $control->label ?: ( $framework['control']['label'] ?? '' ) );
		if ( '' === $label ) {
			$label = self::humanize( $setting->id );
		}
		$described = array(
			'id'            => $setting->id,
			'label'         => $label,
			'description'   => self::text( $control->description ?: ( $framework['control']['description'] ?? '' ) ),
			'section'       => (string) $control->section,
			'section_title' => trim( ( $section['panel'] ? $section['panel'] . ' › ' : '' ) . $section['title'] ),
			'type'          => $kind,
			'storage'       => 'option' === $setting->type ? 'option' : 'theme_mod',
			'default'       => $setting->default,
		);
		if ( null !== $choices ) {
			$described['choices'] = $choices;
		}
		$attrs = is_array( $control->input_attrs ) ? $control->input_attrs : array();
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
		if ( 'image' === $kind ) {
			$described['description'] = trim( $described['description'] . ' ' . __( 'Send an image URL from the Media Library (or an attachment id for cropped-image settings).', 'wpzoom-ai-connect' ) );
		}
		return $described;
	}

	/* ---------- reads ---------- */

	/**
	 * Every settable option, described, optionally filtered.
	 *
	 * @param array $args { section?: string, search?: string, include_values?: bool }
	 */
	public static function all( array $args = array() ): array {
		$section_filter = isset( $args['section'] ) ? sanitize_key( (string) $args['section'] ) : '';
		$search         = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
		$include_values = ! isset( $args['include_values'] ) || (bool) $args['include_values'];

		$grouped   = array();
		$counts    = array();
		$titles    = array();
		foreach ( self::catalog() as $id => $described ) {
			$section = $described['section'];
			$counts[ $section ] = ( $counts[ $section ] ?? 0 ) + 1;
			$titles[ $section ] = $described['section_title'];
			if ( $section_filter && $section_filter !== sanitize_key( $section ) ) {
				continue;
			}
			if ( $search ) {
				$haystack = strtolower( $id . ' ' . $described['label'] . ' ' . $described['description'] . ' ' . $described['section_title'] );
				if ( false === strpos( $haystack, $search ) ) {
					continue;
				}
			}
			if ( $include_values ) {
				$described['value'] = self::get_value( $described );
			}
			$grouped[ $section ][] = $described;
		}

		$sections = array();
		$total    = 0;
		foreach ( $grouped as $section => $items ) {
			$total     += count( $items );
			$sections[] = array( 'id' => $section, 'title' => $titles[ $section ], 'settings' => $items );
		}
		$available = array();
		foreach ( $counts as $section => $count ) {
			$available[] = array( 'id' => $section, 'title' => $titles[ $section ], 'settings' => $count );
		}
		return array(
			'sections'           => $sections,
			'total'              => $total,
			'available_sections' => $available,
		);
	}

	public static function describe( string $id, bool $include_value = true ): ?array {
		$catalog = self::catalog();
		if ( ! isset( $catalog[ $id ] ) ) {
			return null;
		}
		$described = $catalog[ $id ];
		if ( $include_value ) {
			$described['value'] = self::get_value( $described );
		}
		return $described;
	}

	/** @return mixed */
	public static function get_value( array $described ) {
		$manager = self::manager();
		$setting = $manager->get_setting( $described['id'] );
		if ( $setting ) {
			$value = $setting->value();
			return $value;
		}
		return 'option' === $described['storage'] ? get_option( $described['id'], $described['default'] ) : get_theme_mod( $described['id'], $described['default'] );
	}

	/**
	 * Every color setting with its section, label and current value, for the accessibility check's contrast pairs.
	 * Core's background_color is stored without "#"; it is returned with one.
	 *
	 * @return array[] id, label, section, section_title, value.
	 */
	public static function colors(): array {
		$out = array();
		foreach ( self::catalog() as $id => $described ) {
			if ( 'color' !== $described['type'] ) {
				continue;
			}
			$value = self::get_value( $described );
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( preg_match( '/^[0-9a-f]{3}([0-9a-f]{3})?$/i', $value ) ) {
				$value = '#' . $value;
			}
			$out[] = array(
				'id'            => (string) $id,
				'label'         => $described['label'],
				'section'       => $described['section'],
				'section_title' => $described['section_title'],
				'value'         => $value,
			);
		}
		return $out;
	}

	/* ---------- writes ---------- */

	/**
	 * Validates, sanitizes and stores several settings; nothing is written unless every id and value is valid.
	 *
	 * @param array<string, mixed> $settings id => new value
	 * @return array|WP_Error
	 */
	public static function update( array $settings ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'wpzoom_no_theme_settings', __( 'The active theme registers no Customizer settings this user may change.', 'wpzoom-ai-connect' ) );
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
			$setting = self::manager()->get_setting( $described['id'] );
			if ( ! $setting && ! empty( $described['sanitize'] ) && is_scalar( $clean ) ) {
				try {
					$clean = call_user_func( $described['sanitize'], $clean );
				} catch ( Throwable $e ) {
					// A sanitizer that needs the Customizer context: keep the coerced value.
				}
			}
			if ( $setting ) {
				$sanitized = $setting->sanitize( $clean );
				if ( is_wp_error( $sanitized ) ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s": %s', $id, $sanitized->get_error_message() ) );
				}
				if ( null === $sanitized && null !== $clean ) {
					return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" rejected the value by its own validation.', $id ) );
				}
				$clean = $sanitized;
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
				/* translators: %s: the unknown setting ids, each with suggestions, separated by semicolons. */
				sprintf( __( 'Unknown theme setting(s): %s. Nothing was changed. Use wpzoom/list-theme-settings to see the available ids.', 'wpzoom-ai-connect' ), implode( '; ', $lines ) ),
				array( 'unknown' => $unknown )
			);
		}

		$updated = array();
		foreach ( $plan as list( $described, $clean ) ) {
			$before = self::get_value( $described );
			self::write( $described, $clean );
			$updated[] = array(
				'id'      => $described['id'],
				'label'   => $described['label'],
				'section' => $described['section_title'],
				'before'  => $before,
				'after'   => self::get_value( $described ),
			);
		}
		return array( 'updated' => $updated, 'preview_url' => home_url( '/' ) );
	}

	/** Writes a theme_mod or option, including one level of `base[key]` ids. */
	private static function write( array $described, $value ): void {
		$id = $described['id'];
		if ( preg_match( '/^([^\[]+)\[([^\]]+)\]$/', $id, $m ) ) {
			$base = $m[1];
			$key  = $m[2];
			if ( 'option' === $described['storage'] ) {
				$current         = (array) get_option( $base, array() );
				$current[ $key ] = $value;
				update_option( $base, $current );
			} else {
				$current         = (array) get_theme_mod( $base, array() );
				$current[ $key ] = $value;
				set_theme_mod( $base, $current );
			}
			return;
		}
		if ( 'option' === $described['storage'] ) {
			update_option( $id, $value );
		} else {
			set_theme_mod( $id, $value );
		}
	}

	/** Settable ids that look like the given one, for error messages. */
	public static function suggest( string $id, int $max = 3 ): array {
		$scores = array();
		foreach ( array_keys( self::catalog() ) as $candidate ) {
			similar_text( strtolower( $id ), strtolower( $candidate ), $percent );
			if ( $percent > 45 || false !== strpos( $candidate, $id ) || false !== strpos( $id, $candidate ) ) {
				$scores[ $candidate ] = $percent;
			}
		}
		arsort( $scores );
		return array_slice( array_keys( $scores ), 0, $max );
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
				if ( is_int( $value ) && in_array( $value, array( 0, 1 ), true ) ) {
					$value = (bool) $value;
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
				if ( in_array( $default, array( 'yes', 'no' ), true ) ) {
					return $value ? 'yes' : 'no';
				}
				if ( is_int( $default ) || is_string( $default ) && in_array( $default, array( '0', '1' ), true ) ) {
					return $value ? 1 : 0;
				}
				return $value;

			case 'choice':
				$keys = array_column( $described['choices'], 'value' );
				if ( is_string( $value ) || is_numeric( $value ) ) {
					$value = (string) $value;
					if ( in_array( $value, $keys, true ) ) {
						return $value;
					}
					foreach ( $described['choices'] as $choice ) {
						if ( 0 === strcasecmp( $choice['label'], $value ) ) {
							return $choice['value'];
						}
					}
				}
				return new WP_Error( 'wpzoom_invalid_value', sprintf( '"%s" must be one of: %s.', $id, implode( ', ', array_slice( $keys, 0, 40 ) ) ) );

			case 'color':
				if ( '' === $value || null === $value ) {
					return '';
				}
				if ( is_string( $value ) && preg_match( '/^rgba?\(/i', trim( $value ) ) ) {
					return trim( $value ); // Some controls store rgba.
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

			case 'image':
				if ( is_numeric( $value ) ) {
					return (int) $value;
				}
				return is_string( $value ) ? esc_url_raw( $value ) : '';
		}
		if ( is_array( $value ) ) {
			return $value;
		}
		return is_string( $value ) ? wp_kses_post( $value ) : $value;
	}

	/* ---------- helpers ---------- */

	/** @return array<int, array{value: string, label: string}> */
	private static function choices( $choices ): array {
		$out = array();
		foreach ( (array) $choices as $value => $label ) {
			if ( is_array( $label ) ) {
				$label = $label['label'] ?? $label['title'] ?? $label['name'] ?? reset( $label );
			}
			$label = self::text( is_scalar( $label ) ? (string) $label : (string) $value );
			if ( '' === $label || preg_match( '#^(https?:)?//#i', $label ) || preg_match( '/\.(png|jpe?g|svg|gif|webp)$/i', $label ) ) {
				$label = self::humanize( (string) $value );
			}
			$out[] = array( 'value' => (string) $value, 'label' => $label );
		}
		return $out;
	}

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

	private static function humanize( string $value ): string {
		$words = preg_replace( '/^(wpz_|wpzoom_|inspiro_)/', '', $value );
		$words = trim( preg_replace( '/[_\-\[\]]+/', ' ', $words ) );
		return ucfirst( $words );
	}

	private static function text( $value ): string {
		return trim( wp_strip_all_tags( html_entity_decode( (string) $value ) ) );
	}
}
