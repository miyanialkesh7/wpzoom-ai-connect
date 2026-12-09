<?php
/**
 * Business details and opening hours, saved once (option wpzoom_ai_connect_business) and shown with the
 * "AI Connect Business Info" block (wpzoom-ai-connect/business) or the [wpzoom_ai_business] shortcode. The front
 * page also carries them as LocalBusiness structured data, unless that is switched off.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Business {

	const OPTION = 'wpzoom_ai_connect_business';
	const DAYS   = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
	const TEXT   = array( 'name', 'phone', 'street', 'city', 'region', 'postal_code', 'country', 'price_range', 'hours_note' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		add_shortcode( 'wpzoom_ai_business', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'structured_data' ), 30 );
	}

	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'wpzoom-ai-connect/business',
			array(
				'api_version'     => 3,
				'title'           => __( 'AI Connect Business Info', 'wpzoom-ai-connect' ),
				'description'     => __( 'Shows the business address, contact details and opening hours saved with WPZOOM AI Connect.', 'wpzoom-ai-connect' ),
				'category'        => 'widgets',
				'icon'            => 'clock',
				'attributes'      => array( 'show' => array( 'type' => 'string', 'default' => 'all' ) ),
				'supports'        => array( 'html' => false ),
				'render_callback' => static function ( $attributes ) {
					return self::render( (string) ( $attributes['show'] ?? 'all' ), true );
				},
			)
		);
	}

	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/** What get-business-info reports. */
	public static function describe(): array {
		$info = self::get();
		return array(
			'business'       => $info ?: null,
			'show_on_a_page' => array(
				'block'     => '<!-- wp:wpzoom-ai-connect/business {"show":"all"} /-->',
				'shortcode' => '[wpzoom_ai_business show="all"]',
				'show'      => 'all, contact (name, address, phone, email) or hours',
			),
			'note'           => $info
				? __( 'The front page carries these details as LocalBusiness structured data unless "structured_data" is false.', 'wpzoom-ai-connect' )
				: __( 'Nothing saved yet. Save the details with wpzoom/save-business-info.', 'wpzoom-ai-connect' ),
		);
	}

	/**
	 * Saves the details the AI passes over what is there: a key left out keeps its value, an empty string clears it.
	 *
	 * @return array|WP_Error
	 */
	public static function save( array $in ) {
		$info = self::get();
		foreach ( self::TEXT as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$info[ $key ] = substr( sanitize_text_field( (string) $in[ $key ] ), 0, 200 );
			}
		}
		if ( array_key_exists( 'email', $in ) ) {
			$email = sanitize_email( (string) $in['email'] );
			if ( '' !== (string) $in['email'] && ! is_email( $email ) ) {
				return new WP_Error( 'email', __( 'email is not a valid address.', 'wpzoom-ai-connect' ) );
			}
			$info['email'] = $email;
		}
		if ( array_key_exists( 'map_url', $in ) ) {
			$info['map_url'] = esc_url_raw( (string) $in['map_url'], array( 'http', 'https' ) );
		}
		if ( array_key_exists( 'type', $in ) ) {
			$type = preg_replace( '/[^A-Za-z]/', '', (string) $in['type'] );
			$info['type'] = '' !== $type ? $type : 'LocalBusiness';
		}
		if ( array_key_exists( 'structured_data', $in ) ) {
			$info['structured_data'] = (bool) $in['structured_data'];
		}
		if ( isset( $in['hours'] ) && is_array( $in['hours'] ) ) {
			$hours = isset( $info['hours'] ) && is_array( $info['hours'] ) ? $info['hours'] : array();
			foreach ( $in['hours'] as $day => $spans ) {
				$day = strtolower( (string) $day );
				if ( ! in_array( $day, self::DAYS, true ) ) {
					/* translators: %s: what was passed as a day */
					return new WP_Error( 'day', sprintf( __( '"%s" is not a day. Use monday to sunday.', 'wpzoom-ai-connect' ), $day ) );
				}
				$clean = array();
				foreach ( (array) $spans as $span ) {
					$open  = is_array( $span ) ? (string) ( $span['open'] ?? '' ) : '';
					$close = is_array( $span ) ? (string) ( $span['close'] ?? '' ) : '';
					if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $open ) || ! preg_match( '/^([01]\d|2[0-4]):[0-5]\d$/', $close ) ) {
						/* translators: %s: day name */
						return new WP_Error( 'hours', sprintf( __( 'Hours for %s must be a list of { "open": "09:00", "close": "17:00" } in 24-hour time; an empty list means closed.', 'wpzoom-ai-connect' ), $day ) );
					}
					$clean[] = array( 'open' => $open, 'close' => $close );
				}
				$hours[ $day ] = array_slice( $clean, 0, 3 );
			}
			$info['hours'] = $hours;
		}
		$info['updated'] = gmdate( 'c' );
		update_option( self::OPTION, $info, true );
		return array_merge( array( 'saved' => true ), self::describe() );
	}

	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'show' => 'all' ), (array) $atts, 'wpzoom_ai_business' );
		return self::render( (string) $atts['show'], false );
	}

	private static function time( string $hhmm ): string {
		return '24:00' === $hhmm ? date_i18n( get_option( 'time_format' ), strtotime( '2000-01-01 00:00' ) ) : date_i18n( get_option( 'time_format' ), strtotime( '2000-01-01 ' . $hhmm ) );
	}

	public static function render( string $show, bool $is_block ): string {
		global $wp_locale;
		$info = self::get();
		$show = in_array( $show, array( 'all', 'contact', 'hours' ), true ) ? $show : 'all';
		if ( ! $info ) {
			return current_user_can( 'edit_posts' ) ? '<p><em>' . esc_html__( 'AI Connect Business Info: no business details saved yet.', 'wpzoom-ai-connect' ) . '</em></p>' : '';
		}
		WPZOOM_AI_Display::style();
		$html = '';
		if ( 'hours' !== $show ) {
			$lines = array();
			if ( ! empty( $info['name'] ) ) {
				$lines[] = '<strong>' . esc_html( $info['name'] ) . '</strong>';
			}
			if ( ! empty( $info['street'] ) ) {
				$lines[] = esc_html( $info['street'] );
			}
			$city = trim( implode( ' ', array_filter( array( $info['postal_code'] ?? '', $info['city'] ?? '' ) ) ) );
			$city = implode( ', ', array_filter( array( $city, $info['region'] ?? '' ) ) );
			if ( '' !== $city ) {
				$lines[] = esc_html( $city );
			}
			if ( ! empty( $info['country'] ) ) {
				$lines[] = esc_html( $info['country'] );
			}
			if ( ! empty( $info['phone'] ) ) {
				$lines[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $info['phone'] ) ) . '">' . esc_html( $info['phone'] ) . '</a>';
			}
			if ( ! empty( $info['email'] ) ) {
				$lines[] = '<a href="' . esc_url( 'mailto:' . $info['email'] ) . '">' . esc_html( $info['email'] ) . '</a>';
			}
			if ( ! empty( $info['map_url'] ) ) {
				$lines[] = '<a href="' . esc_url( $info['map_url'] ) . '">' . esc_html__( 'Get directions', 'wpzoom-ai-connect' ) . '</a>';
			}
			if ( $lines ) {
				$html .= '<address>' . implode( '<br>', $lines ) . '</address>';
			}
		}
		if ( 'contact' !== $show && ! empty( $info['hours'] ) && is_array( $info['hours'] ) ) {
			$start = (int) get_option( 'start_of_week', 1 );
			$html .= '<div><table class="wpzai-hours"><tbody>';
			for ( $i = 0; $i < 7; $i++ ) {
				$n   = ( $start + $i ) % 7;
				$day = self::DAYS[ $n ];
				if ( ! array_key_exists( $day, $info['hours'] ) ) {
					continue;
				}
				$spans = array();
				foreach ( (array) $info['hours'][ $day ] as $span ) {
					$spans[] = esc_html( self::time( $span['open'] ) . ' - ' . self::time( $span['close'] ) );
				}
				$html .= '<tr><th scope="row">' . esc_html( $wp_locale->get_weekday( $n ) ) . '</th><td>' . ( $spans ? implode( '<br>', $spans ) : esc_html__( 'Closed', 'wpzoom-ai-connect' ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
			if ( ! empty( $info['hours_note'] ) ) {
				$html .= '<p class="wpzai-hours__note">' . esc_html( $info['hours_note'] ) . '</p>';
			}
			$html .= '</div>';
		}
		if ( '' === $html ) {
			return '';
		}
		$attrs = $is_block ? get_block_wrapper_attributes( array( 'class' => 'wpzai-business' ) ) : 'class="wpzai-business"';
		return '<div ' . $attrs . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}

	/** LocalBusiness structured data on the front page. */
	public static function structured_data() {
		$info = self::get();
		if ( ! is_front_page() || empty( $info['name'] ) || ( isset( $info['structured_data'] ) && ! $info['structured_data'] ) ) {
			return;
		}
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => $info['type'] ?? 'LocalBusiness',
			'name'     => $info['name'],
			'url'      => home_url( '/' ),
		);
		foreach ( array( 'phone' => 'telephone', 'email' => 'email', 'price_range' => 'priceRange', 'map_url' => 'hasMap' ) as $key => $prop ) {
			if ( ! empty( $info[ $key ] ) ) {
				$data[ $prop ] = $info[ $key ];
			}
		}
		$address = array_filter( array(
			'streetAddress'   => $info['street'] ?? '',
			'addressLocality' => $info['city'] ?? '',
			'addressRegion'   => $info['region'] ?? '',
			'postalCode'      => $info['postal_code'] ?? '',
			'addressCountry'  => $info['country'] ?? '',
		) );
		if ( $address ) {
			$data['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
		}
		$spec = array();
		foreach ( (array) ( $info['hours'] ?? array() ) as $day => $spans ) {
			foreach ( (array) $spans as $span ) {
				$spec[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . ucfirst( $day ), 'opens' => $span['open'], 'closes' => '24:00' === $span['close'] ? '23:59' : $span['close'] );
			}
		}
		if ( $spec ) {
			$data['openingHoursSpecification'] = $spec;
		}
		$data = apply_filters( 'wpzoom_ai_connect_business_structured_data', $data, $info );
		if ( $data ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON.
		}
	}
}
