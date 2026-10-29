<?php
/**
 * WPZOOM block patterns: the design sections the theme (and Inspiro Patterns) ship,
 * listed for an AI and inserted into pages as blocks.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Patterns {

	/**
	 * Pattern categories and name prefixes that count as WPZOOM design patterns.
	 */
	const CATEGORIES = array( 'inspiro', 'inspiro-patterns', 'wpzoom' );
	const PREFIXES   = array( 'wpzoom/', 'inspiro/', 'inspiro-patterns/', 'inspiro-lite/' );

	/**
	 * Makes sure the theme's `patterns/` folder is registered in this request. Core does it
	 * on `init`, but only for admin and block-editor contexts.
	 */
	public static function ensure_registered(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		if ( ! function_exists( '_register_theme_block_patterns' ) ) {
			return;
		}
		$registry = WP_Block_Patterns_Registry::get_instance();
		foreach ( $registry->get_all_registered() as $pattern ) {
			if ( self::is_wpzoom( $pattern ) ) {
				return; // Already there.
			}
		}
		_register_theme_block_patterns();
	}

	/**
	 * @return array<int, array> Patterns, each: slug, title, description, keywords, categories, source.
	 */
	public static function all( string $search = '' ): array {
		self::ensure_registered();
		$search   = strtolower( trim( $search ) );
		$patterns = array();
		foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( ! self::is_wpzoom( $pattern ) || ( isset( $pattern['inserter'] ) && false === $pattern['inserter'] ) ) {
				continue;
			}
			$item = self::describe( $pattern );
			if ( $search ) {
				$haystack = strtolower( implode( ' ', array( $item['slug'], $item['title'], $item['description'], implode( ' ', $item['keywords'] ) ) ) );
				if ( false === strpos( $haystack, $search ) ) {
					continue;
				}
			}
			$patterns[] = $item;
		}
		usort(
			$patterns,
			static function ( $a, $b ) {
				return strcmp( $a['title'], $b['title'] );
			}
		);
		return $patterns;
	}

	/**
	 * Inserts a pattern's blocks into an existing page/post or a new draft page.
	 *
	 * @param array $args { pattern: string, page_id?: int, new_page_title?: string, position?: 'append'|'prepend' }
	 * @return array|WP_Error
	 */
	public static function insert( array $args ) {
		self::ensure_registered();
		$slug    = isset( $args['pattern'] ) ? trim( (string) $args['pattern'] ) : '';
		$pattern = $slug ? WP_Block_Patterns_Registry::get_instance()->get_registered( $slug ) : null;
		if ( ! $pattern ) {
			$known = array_column( self::all(), 'slug' );
			return new WP_Error(
				'wpzoom_unknown_pattern',
				sprintf( 'Unknown pattern "%s". Available: %s.', $slug, implode( ', ', $known ) )
			);
		}

		$position = ( isset( $args['position'] ) && 'prepend' === $args['position'] ) ? 'prepend' : 'append';
		$content  = trim( (string) $pattern['content'] );
		if ( '' === $content ) {
			return new WP_Error( 'wpzoom_empty_pattern', sprintf( 'Pattern "%s" has no content.', $slug ) );
		}

		$page_id = isset( $args['page_id'] ) ? (int) $args['page_id'] : 0;
		$created = false;
		if ( $page_id ) {
			$post = get_post( $page_id );
			if ( ! $post ) {
				return new WP_Error( 'wpzoom_page_not_found', sprintf( 'No page or post with id %d.', $page_id ) );
			}
		} else {
			$title = isset( $args['new_page_title'] ) ? sanitize_text_field( (string) $args['new_page_title'] ) : '';
			if ( '' === $title ) {
				return new WP_Error( 'wpzoom_missing_target', 'Send page_id to add to an existing page, or new_page_title to create a draft page.' );
			}
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_content' => '',
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				return $page_id;
			}
			$created = true;
			$post    = get_post( $page_id );
		}

		$existing = trim( (string) $post->post_content );
		if ( '' === $existing ) {
			$new = $content;
		} elseif ( 'prepend' === $position ) {
			$new = $content . "\n\n" . $existing;
		} else {
			$new = $existing . "\n\n" . $content;
		}

		$result = wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => wp_slash( $new ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$post = get_post( $page_id );

		$blocks = array_filter(
			parse_blocks( $content ),
			static function ( $block ) {
				return ! empty( $block['blockName'] );
			}
		);

		return array(
			'page_id'      => $page_id,
			'title'        => $post->post_title,
			'status'       => $post->post_status,
			'created'      => $created,
			'pattern'      => $slug,
			'position'     => $position,
			'blocks_added' => count( $blocks ),
			'edit_url'     => get_edit_post_link( $page_id, 'raw' ),
			'preview_url'  => 'publish' === $post->post_status ? get_permalink( $page_id ) : get_preview_post_link( $page_id ),
			'note'         => __( 'The pattern carries demo text and images. Replace them with the site\'s own content, then publish the page.', 'wpzoom-ai-connect' ),
		);
	}

	private static function is_wpzoom( array $pattern ): bool {
		$name = (string) ( $pattern['name'] ?? '' );
		foreach ( self::PREFIXES as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		$categories = isset( $pattern['categories'] ) ? (array) $pattern['categories'] : array();
		return (bool) array_intersect( $categories, self::CATEGORIES );
	}

	private static function describe( array $pattern ): array {
		$name = (string) $pattern['name'];
		return array(
			'slug'        => $name,
			'title'       => trim( wp_strip_all_tags( (string) ( $pattern['title'] ?? $name ) ) ),
			'description' => trim( wp_strip_all_tags( (string) ( $pattern['description'] ?? '' ) ) ),
			'keywords'    => array_values( array_map( 'strval', (array) ( $pattern['keywords'] ?? array() ) ) ),
			'categories'  => array_values( array_map( 'strval', (array) ( $pattern['categories'] ?? array() ) ) ),
			'source'      => 0 === strpos( $name, 'wpzoom/' ) ? 'theme' : 'plugin',
		);
	}
}
