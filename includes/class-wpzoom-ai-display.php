<?php
/**
 * Shows entries of a content type made by AI Connect on a page: the "AI Connect Entries" block
 * (wpzoom-ai-connect/entries) and the [wpzoom_ai_entries] shortcode for classic editors and page builders.
 * Layouts: cards, list, faq, quotes and table. CRM types (leads, bookings) are never shown: they hold what visitors
 * typed into a form.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Display {

	const LAYOUTS = array( 'cards', 'list', 'faq', 'quotes', 'table' );
	const ORDERS  = array( 'manual', 'newest', 'title' );

	/** Set while an entry's content is rendered, so an entry holding the block itself does not loop. */
	private static $rendering = false;

	/** Whether a page already carries FAQ markup: search engines expect one FAQPage per page. */
	private static $faq_markup_done = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		add_shortcode( 'wpzoom_ai_entries', array( __CLASS__, 'shortcode' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'wpzoom-ai-connect/entries',
			array(
				'api_version'     => 3,
				'title'           => __( 'AI Connect Entries', 'wpzoom-ai-connect' ),
				'description'     => __( 'Shows the entries of a content type made with WPZOOM AI Connect: services, testimonials, FAQs and more.', 'wpzoom-ai-connect' ),
				'category'        => 'widgets',
				'icon'            => 'grid-view',
				'attributes'      => array(
					'type'    => array( 'type' => 'string', 'default' => '' ),
					'layout'  => array( 'type' => 'string', 'default' => 'cards' ),
					'columns' => array( 'type' => 'number', 'default' => 3 ),
					'limit'   => array( 'type' => 'number', 'default' => 12 ),
					'fields'  => array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'string' ) ),
					'orderby' => array( 'type' => 'string', 'default' => 'manual' ),
					'where'   => array( 'type' => 'string', 'default' => '' ),
				),
				'supports'        => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
				'render_callback' => static function ( $attributes ) {
					return self::render( (array) $attributes, true );
				},
			)
		);
	}

	public static function editor_assets() {
		$types = array();
		foreach ( WPZOOM_AI_Custom_Types::all() as $type ) {
			if ( 'crm' !== ( $type['kind'] ?? '' ) ) {
				$types[] = array( 'value' => $type['slug'], 'label' => $type['plural'] );
			}
		}
		wp_enqueue_script( 'wpzoom-ai-blocks', plugins_url( 'assets/blocks/blocks.js', WPZOOM_AI_CONNECT_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), WPZOOM_AI_CONNECT_VERSION, true );
		wp_add_inline_script( 'wpzoom-ai-blocks', 'window.wpzoomAiBlocks = ' . wp_json_encode( array( 'types' => $types, 'layouts' => self::LAYOUTS ) ) . ';', 'before' );
	}

	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'type' => '', 'layout' => 'cards', 'columns' => 3, 'limit' => 12, 'fields' => '', 'orderby' => 'manual', 'where' => '' ), (array) $atts, 'wpzoom_ai_entries' );
		return self::render( $atts, false );
	}

	/** A note only people who edit the site see, so an empty block explains itself in the editor. */
	private static function hint( string $text ): string {
		return current_user_can( 'edit_posts' ) ? '<p class="wpzai-hint"><em>' . esc_html( $text ) . '</em></p>' : '';
	}

	public static function render( array $atts, bool $is_block ): string {
		$slug = sanitize_key( (string) ( $atts['type'] ?? '' ) );
		$type = $slug ? WPZOOM_AI_Custom_Types::get( $slug ) : null;
		if ( ! $type || ! post_type_exists( $slug ) ) {
			return self::hint( __( 'AI Connect Entries: choose a content type to show.', 'wpzoom-ai-connect' ) );
		}
		if ( 'crm' === $type['kind'] ) {
			return self::hint( __( 'AI Connect Entries: leads and other form entries are private and are not shown on pages.', 'wpzoom-ai-connect' ) );
		}
		$layout  = in_array( $atts['layout'] ?? '', self::LAYOUTS, true ) ? $atts['layout'] : 'cards';
		$columns = min( 4, max( 1, (int) ( $atts['columns'] ?? 3 ) ) );
		$orderby = in_array( $atts['orderby'] ?? '', self::ORDERS, true ) ? $atts['orderby'] : 'manual';
		$wanted  = is_array( $atts['fields'] ?? null ) ? $atts['fields'] : preg_split( '/[\s,]+/', (string) ( $atts['fields'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
		$by_key  = array();
		foreach ( (array) $type['fields'] as $f ) {
			$by_key[ $f['key'] ] = $f;
		}
		$fields = array();
		foreach ( array_map( 'sanitize_key', (array) $wanted ) as $key ) {
			if ( isset( $by_key[ $key ] ) ) {
				$fields[] = $by_key[ $key ];
			}
		}

		$args = array(
			'post_type'      => $slug,
			'post_status'    => 'publish',
			'posts_per_page' => min( 100, max( 1, (int) ( $atts['limit'] ?? 12 ) ) ),
			'no_found_rows'  => true,
			'orderby'        => 'newest' === $orderby ? array( 'date' => 'DESC' ) : ( 'title' === $orderby ? array( 'title' => 'ASC' ) : array( 'menu_order' => 'ASC', 'date' => 'ASC' ) ),
		);
		$where = explode( ':', (string) ( $atts['where'] ?? '' ), 2 );
		if ( 2 === count( $where ) && isset( $by_key[ sanitize_key( $where[0] ) ] ) && '' !== trim( $where[1] ) ) {
			$args['meta_query'] = array( array( 'key' => WPZOOM_AI_Custom_Types::META . sanitize_key( $where[0] ), 'value' => sanitize_text_field( $where[1] ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$posts = get_posts( $args );
		if ( ! $posts ) {
			/* translators: %s: content type name, e.g. "Services" */
			return self::hint( sprintf( __( 'AI Connect Entries: no published %s yet.', 'wpzoom-ai-connect' ), strtolower( $type['plural'] ) ) );
		}

		self::style();
		$class = 'wpzai-entries wpzai-entries--' . $layout;
		$attrs = $is_block
			? get_block_wrapper_attributes( array( 'class' => $class, 'style' => '--wpzai-cols:' . $columns ) )
			: 'class="' . esc_attr( $class ) . '" style="--wpzai-cols:' . (int) $columns . '"';
		$link  = ! empty( $type['public'] );
		$html  = '';
		$faq   = array();

		if ( 'table' === $layout ) {
			$html .= '<table class="wpzai-table"><thead><tr><th scope="col">' . esc_html( $type['singular'] ) . '</th>';
			foreach ( $fields as $f ) {
				$html .= '<th scope="col">' . esc_html( $f['label'] ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';
			foreach ( $posts as $post ) {
				$html .= '<tr><th scope="row">' . self::title( $post, $link ) . '</th>';
				foreach ( $fields as $f ) {
					$html .= '<td>' . self::value( $f, $post->ID ) . '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		} else {
			foreach ( $posts as $post ) {
				if ( 'faq' === $layout ) {
					$answer = self::content( $post );
					$html  .= '<details class="wpzai-faq__item"><summary>' . esc_html( get_the_title( $post ) ) . '</summary><div class="wpzai-faq__answer">' . $answer . '</div></details>';
					$plain  = trim( wp_strip_all_tags( $answer ) );
					if ( '' !== $plain ) {
						$faq[] = array( '@type' => 'Question', 'name' => wp_strip_all_tags( get_the_title( $post ) ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $plain ) );
					}
				} elseif ( 'quotes' === $layout ) {
					$rating = isset( $by_key['rating'] ) ? (int) round( (float) get_post_meta( $post->ID, WPZOOM_AI_Custom_Types::META . 'rating', true ) ) : 0;
					$role   = isset( $by_key['role'] ) ? (string) get_post_meta( $post->ID, WPZOOM_AI_Custom_Types::META . 'role', true ) : '';
					$html  .= '<figure class="wpzai-quote"><blockquote>' . self::content( $post ) . '</blockquote>';
					if ( $rating > 0 ) {
						$rating = min( 5, $rating );
						/* translators: %d: number of stars */
						$html .= '<div class="wpzai-stars" role="img" aria-label="' . esc_attr( sprintf( __( '%d out of 5 stars', 'wpzoom-ai-connect' ), $rating ) ) . '">' . str_repeat( '★', $rating ) . '</div>';
					}
					$html .= '<figcaption>' . get_the_post_thumbnail( $post, 'thumbnail', array( 'class' => 'wpzai-quote__photo' ) ) . '<span><strong>' . esc_html( get_the_title( $post ) ) . '</strong>' . ( '' !== $role ? '<small>' . esc_html( $role ) . '</small>' : '' ) . '</span></figcaption></figure>';
				} else {
					$text  = has_excerpt( $post ) ? '<p>' . esc_html( get_the_excerpt( $post ) ) . '</p>' : ( 'list' === $layout ? self::content( $post ) : ( '' !== trim( $post->post_content ) ? '<p>' . esc_html( wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30 ) ) . '</p>' : '' ) );
					$html .= '<article class="wpzai-card">' . ( 'cards' === $layout ? get_the_post_thumbnail( $post, 'medium_large' ) : '' ) . '<h3>' . self::title( $post, $link ) . '</h3>' . $text;
					if ( $fields ) {
						$html .= '<ul class="wpzai-meta">';
						foreach ( $fields as $f ) {
							$v = self::value( $f, $post->ID );
							if ( '' !== $v ) {
								$html .= '<li><span>' . esc_html( $f['label'] ) . '</span> ' . $v . '</li>';
							}
						}
						$html .= '</ul>';
					}
					$html .= '</article>';
				}
			}
		}
		if ( $faq && ! self::$faq_markup_done ) {
			self::$faq_markup_done = true;
			$html                 .= '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
		}
		return '<div ' . $attrs . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}

	private static function title( WP_Post $post, bool $link ): string {
		$title = esc_html( get_the_title( $post ) );
		return $link ? '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . $title . '</a>' : $title;
	}

	/** An entry's own content as HTML. */
	private static function content( WP_Post $post ): string {
		if ( self::$rendering || '' === trim( $post->post_content ) ) {
			return '';
		}
		self::$rendering = true;
		$html            = has_blocks( $post->post_content ) ? do_blocks( $post->post_content ) : wpautop( $post->post_content );
		self::$rendering = false;
		return wp_kses_post( $html );
	}

	/** One field's value as HTML. */
	private static function value( array $f, int $post_id ): string {
		$v = get_post_meta( $post_id, WPZOOM_AI_Custom_Types::META . $f['key'], true );
		if ( '' === $v || null === $v ) {
			return '';
		}
		switch ( $f['type'] ) {
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $v ) . '">' . esc_html( $v ) . '</a>';
			case 'phone':
				return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $v ) ) . '">' . esc_html( $v ) . '</a>';
			case 'url':
				return '<a href="' . esc_url( $v ) . '">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( (string) $v ) ) ) . '</a>';
			case 'image':
				return wp_get_attachment_image( (int) $v, 'medium' );
			case 'checkbox':
				return $v ? esc_html__( 'Yes', 'wpzoom-ai-connect' ) : esc_html__( 'No', 'wpzoom-ai-connect' );
			case 'date':
				$time = strtotime( (string) $v );
				return esc_html( $time ? wp_date( get_option( 'date_format' ), $time ) : (string) $v );
			case 'textarea':
				return nl2br( esc_html( (string) $v ) );
			default:
				return esc_html( (string) $v );
		}
	}

	/** The layouts' styles: the theme's fonts and colors, hairlines mixed from the text color. */
	public static function style() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$line = 'rgba(128,128,128,.3)';
		$css  = '.wpzai-entries{--wpzai-line:' . $line . ';margin-block:1.5em}'
			. '@supports (color:color-mix(in srgb,red,blue)){.wpzai-entries,.wpzai-business{--wpzai-line:color-mix(in srgb,currentColor 16%,transparent)}}'
			. '.wpzai-entries--cards,.wpzai-entries--quotes{display:grid;gap:24px;grid-template-columns:repeat(var(--wpzai-cols,3),minmax(0,1fr))}'
			. '.wpzai-entries--list{display:grid;gap:20px}'
			. '.wpzai-card,.wpzai-quote{display:flex;flex-direction:column;gap:12px;margin:0;padding:24px;border:1px solid var(--wpzai-line);border-radius:12px}'
			. '.wpzai-entries--list .wpzai-card{padding:0 0 20px;border:0;border-bottom:1px solid var(--wpzai-line);border-radius:0}'
			. '.wpzai-card img{display:block;width:100%;height:auto;aspect-ratio:3/2;object-fit:cover;border-radius:8px}'
			. '.wpzai-card h3{margin:0;font-size:1.2em;line-height:1.3}.wpzai-card p{margin:0}'
			. '.wpzai-meta{display:grid;gap:4px;margin:auto 0 0;padding:12px 0 0;list-style:none;font-size:.9em;border-top:1px solid var(--wpzai-line)}'
			. '.wpzai-meta li{display:flex;justify-content:space-between;gap:16px}.wpzai-meta span{opacity:.7}'
			. '.wpzai-quote blockquote{flex:1 0 auto;margin:0;padding:0;border:0;font-size:1em;font-style:normal}.wpzai-quote blockquote p{margin:0 0 .8em}.wpzai-quote blockquote p:last-child{margin:0}'
			. '.wpzai-stars{color:#e0a326;letter-spacing:2px;line-height:1}'
			. '.wpzai-quote figcaption{display:flex;align-items:center;gap:12px;font-size:.95em}.wpzai-quote figcaption span{display:grid}.wpzai-quote small{opacity:.7}'
			. '.wpzai-quote__photo{width:48px;height:48px;flex:none;border-radius:50%;object-fit:cover}'
			. '.wpzai-faq__item{border-bottom:1px solid var(--wpzai-line)}.wpzai-faq__item summary{padding:16px 0;font-weight:600;cursor:pointer}'
			. '.wpzai-faq__answer{padding:0 0 16px}.wpzai-faq__answer p{margin:0 0 .8em}.wpzai-faq__answer p:last-child{margin:0}'
			. '.wpzai-entries--table{overflow-x:auto}.wpzai-table{width:100%;border-collapse:collapse}'
			. '.wpzai-table th,.wpzai-table td{padding:12px 16px 12px 0;text-align:left;vertical-align:top;border:0;border-bottom:1px solid var(--wpzai-line)}'
			. '.wpzai-business{--wpzai-line:' . $line . ';display:grid;gap:24px;margin-block:1.5em}.wpzai-business address{font-style:normal;line-height:1.7}'
			. '.wpzai-hours{width:100%;max-width:420px;border-collapse:collapse}.wpzai-hours th,.wpzai-hours td{padding:8px 16px 8px 0;text-align:left;font-weight:inherit;border:0;border-bottom:1px solid var(--wpzai-line)}'
			. '.wpzai-hours td{text-align:right;padding-right:0}.wpzai-hours__note{margin:0;font-size:.9em;opacity:.8}'
			. '@media (max-width:900px){.wpzai-entries--cards,.wpzai-entries--quotes{grid-template-columns:repeat(min(var(--wpzai-cols,3),2),minmax(0,1fr))}}'
			. '@media (max-width:600px){.wpzai-entries--cards,.wpzai-entries--quotes{grid-template-columns:minmax(0,1fr)}}';
		wp_register_style( 'wpzoom-ai-entries', false, array(), WPZOOM_AI_CONNECT_VERSION );
		wp_enqueue_style( 'wpzoom-ai-entries' );
		wp_add_inline_style( 'wpzoom-ai-entries', $css );
	}
}
