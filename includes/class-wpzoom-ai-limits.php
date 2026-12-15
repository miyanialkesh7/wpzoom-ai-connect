<?php
/**
 * What the site owner keeps the AI away from, chosen on the AI Connect screen (Settings tab): whole areas (design,
 * menus, the site title, deleting) and single pages or posts it may read but not change.
 *
 * Enforced here, on the site, for requests made with the connection's application password (WPZOOM_AI_Scope), in three
 * places: the request is refused with a reason the AI can pass on, the capabilities behind it are taken away, and a
 * protected page is refused once more when something is about to be saved, whichever way it got there. Everything is
 * allowed until the owner chooses otherwise. Access per content type is WPZOOM_AI_Post_Types.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Limits {

	/** array( 'off' => string[] of AREAS, 'protected' => int[] ) */
	const OPTION = 'wpzoom_ai_connect_limits';

	const AREAS = array( 'design', 'menus', 'identity', 'trash' );

	/** How many pages and posts can be protected. */
	const MAX_PROTECTED = 200;

	/** Abilities that belong to an area, where a capability alone would not tell. */
	const ABILITY_AREAS = array(
		'wpzoom/update-theme-settings' => 'design',
		'wpzoom/update-theme-options'  => 'design',
		'wpzoom/add-custom-css'        => 'design',
		'wpzoom/update-site-identity'  => 'identity',
	);

	/** Abilities that make a new page unless they are given one. The last one works in the background, outside the connection. */
	const MAKES_PAGES = array( 'wpzoom/insert-pattern', 'wpzoom/insert-sections', 'wpzoom/build-page' );

	/** WordPress's own REST routes of an area, under /wp/v2/. */
	const ROUTE_AREAS = array(
		'templates'      => 'design',
		'template-parts' => 'design',
		'global-styles'  => 'design',
		'sidebars'       => 'design',
		'widgets'        => 'design',
		'menus'          => 'menus',
		'menu-items'     => 'menus',
		'menu-locations' => 'menus',
		'navigation'     => 'menus',
	);

	/** Whether the current request works on menus: those need edit_theme_options too, with design switched off as well. */
	private static $menu_route = false;

	public static function init(): void {
		add_filter( 'wp_insert_post_empty_content', array( __CLASS__, 'refuse_save' ), 99, 2 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'refuse_trash' ), 99, 2 );
		// Media has no trash: WordPress deletes the file for good.
		add_filter( 'pre_delete_attachment', array( __CLASS__, 'refuse_trash' ), 99, 2 );
		foreach ( array( 'add', 'update', 'delete' ) as $change ) {
			add_filter( $change . '_post_metadata', array( __CLASS__, 'refuse_meta' ), 99, 2 );
		}
	}

	/* ----- the owner's choices ----- */

	private static function saved(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/** Whether the AI may change an area. */
	public static function may( string $area ): bool {
		return ! in_array( $area, (array) ( self::saved()['off'] ?? array() ), true );
	}

	/** @return int[] The protected pages and posts. */
	public static function protected_ids(): array {
		return array_map( 'intval', (array) ( self::saved()['protected'] ?? array() ) );
	}

	/** Whether a page or post, or the one a revision or autosave belongs to, is protected. */
	public static function is_protected( int $post_id ): bool {
		$ids = self::protected_ids();
		if ( ! $ids || ! $post_id ) {
			return false;
		}
		$post = get_post( $post_id );
		return in_array( $post && 'revision' === $post->post_type ? (int) $post->post_parent : $post_id, $ids, true );
	}

	/** @param string[] $allowed The areas the AI may change. */
	public static function save_areas( array $allowed ): void {
		$saved        = self::saved();
		$saved['off'] = array_values( array_diff( self::AREAS, $allowed ) );
		update_option( self::OPTION, $saved );
	}

	/** @param int[] $ids Pages and posts the AI may not change. */
	public static function save_protected( array $ids ): void {
		$saved              = self::saved();
		$saved['protected'] = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ), static function ( $id ) {
			$post = get_post( $id );
			return $post && in_array( $post->post_type, self::protectable_types(), true );
		} ) ) ), 0, self::MAX_PROTECTED );
		update_option( self::OPTION, $saved );
	}

	/** @return string[] Post types whose items can be protected: everything people see as content. */
	public static function protectable_types(): array {
		return array_values( array_diff( get_post_types( array( 'public' => true, 'show_ui' => true ) ), array( 'attachment' ) ) );
	}

	/* ----- requests ----- */

	private static function reads( string $method ): bool {
		return in_array( strtoupper( $method ), array( 'GET', 'HEAD', 'OPTIONS' ), true );
	}

	private static function error( string $message ): WP_Error {
		return new WP_Error( 'wpzoom_ai_connect_owner_limit', $message . ' ' . __( 'The site owner chose this on the AI Connect screen in WordPress (Settings tab) and can change it there. Tell the user; do not look for another way.', 'wpzoom-ai-connect' ), array( 'status' => 403 ) );
	}

	private static function area_error( string $area ): WP_Error {
		$words = array(
			'design'   => __( 'Design and theme settings are read-only for the AI on this site.', 'wpzoom-ai-connect' ),
			'menus'    => __( 'Menus are read-only for the AI on this site.', 'wpzoom-ai-connect' ),
			'identity' => __( 'The AI may not change the site title and tagline on this site.', 'wpzoom-ai-connect' ),
			'trash'    => __( 'The AI may not delete anything on this site, and not move it to the trash.', 'wpzoom-ai-connect' ),
		);
		return self::error( $words[ $area ] );
	}

	/** Why the owner's choices refuse this request, or null. Called for the connection's requests only. */
	public static function refusal( WP_REST_Request $request ): ?WP_Error {
		$route            = '/' . ltrim( strtolower( $request->get_route() ), '/' );
		$head             = 0 === strpos( $route, '/wp/v2/' ) ? (string) strtok( substr( $route, 7 ), '/' ) : '';
		$area             = self::ROUTE_AREAS[ $head ] ?? '';
		self::$menu_route = 'menus' === $area;
		if ( self::reads( $request->get_method() ) ) {
			return null;
		}
		if ( '' !== $area && ! self::may( $area ) ) {
			return self::area_error( $area );
		}
		if ( preg_match( '#^/wp-abilities/v1/abilities/(.+)/run$#', $route, $m ) ) {
			return self::ability_refusal( $m[1], self::input( $request ) );
		}
		// Pages, posts, media, categories and comments alike. Menus and templates have their own switch.
		if ( 'DELETE' === $request->get_method() && '' === $area && ! self::may( 'trash' ) ) {
			return self::area_error( 'trash' );
		}
		$post = preg_match( '#/(\d+)(?:/|$)#', $route, $m ) ? get_post( (int) $m[1] ) : null;
		// The number may be a term's or a comment's: only a route of the post's own type is a post.
		$own = $post ? strtolower( rest_get_route_for_post( $post ) ) : '';
		if ( '' === $own || 0 !== strpos( $route . '/', $own . '/' ) ) {
			return null;
		}
		return self::is_protected( $post->ID ) ? self::protected_error( $post->ID ) : null;
	}

	/** An ability's input, also from the body of a DELETE request, which WordPress does not read. */
	private static function input( WP_REST_Request $request ): array {
		$input = $request->get_param( 'input' );
		if ( ! is_array( $input ) ) {
			$body  = json_decode( (string) $request->get_body(), true );
			$input = is_array( $body ) ? ( $body['input'] ?? array() ) : array();
		}
		return is_array( $input ) ? $input : array();
	}

	private static function ability_refusal( string $name, array $input ): ?WP_Error {
		$area = self::ABILITY_AREAS[ $name ] ?? '';
		if ( '' !== $area && ! self::may( $area ) ) {
			return self::area_error( $area );
		}
		foreach ( array( 'post_id', 'page_id', 'add_to_page_id', 'id' ) as $key ) {
			if ( ! empty( $input[ $key ] ) && is_numeric( $input[ $key ] ) && self::is_protected( (int) $input[ $key ] ) ) {
				return self::protected_error( (int) $input[ $key ] );
			}
		}
		if ( in_array( $name, self::MAKES_PAGES, true ) && empty( $input['page_id'] ) && ! WPZOOM_AI_Post_Types::may_write( 'page' ) ) {
			return self::error( __( 'Pages are read-only for the AI on this site.', 'wpzoom-ai-connect' ) );
		}
		return null;
	}

	private static function protected_error( int $post_id ): WP_Error {
		return self::error( sprintf( /* translators: %s: page title */ __( '"%s" is protected: the AI may read it, not change it.', 'wpzoom-ai-connect' ), get_the_title( $post_id ) ) );
	}

	/** Content the "deleting" switch covers: all of it and media, not menu links, templates and revisions. */
	private static function is_content( string $post_type ): bool {
		return 'attachment' === $post_type || ! in_array( $post_type, WPZOOM_AI_Trash::NO_TRASH, true );
	}

	/* ----- capabilities ----- */

	/**
	 * Whether the owner's choices take a capability away from the connection. Reading is never limited here.
	 *
	 * @param string   $cap  Capability asked for.
	 * @param string[] $caps Primitive capabilities it maps to.
	 * @param array    $args Context (object ids).
	 */
	public static function denies_cap( string $cap, array $caps, array $args, bool $read_request ): bool {
		if ( $read_request ) {
			return false;
		}
		if ( ! self::$menu_route && ! self::may( 'design' ) && ( 'customize' === $cap || in_array( 'edit_theme_options', $caps, true ) || 'edit_theme_options' === $cap ) ) {
			return true;
		}
		if ( ( 'upload_files' === $cap || in_array( 'upload_files', $caps, true ) ) && ! WPZOOM_AI_Post_Types::mode_allows( WPZOOM_AI_Post_Types::mode( 'attachment' ), false ) ) {
			return true;
		}
		if ( ! in_array( $cap, WPZOOM_AI_Post_Types::WRITE_CAPS, true ) || empty( $args[0] ) || ! is_numeric( $args[0] ) ) {
			return false;
		}
		if ( self::is_protected( (int) $args[0] ) ) {
			return true;
		}
		if ( in_array( $cap, array( 'delete_post', 'delete_page' ), true ) && ! self::may( 'trash' ) ) {
			$post = get_post( (int) $args[0] );
			return $post && self::is_content( $post->post_type );
		}
		return false;
	}

	/* ----- the last check, when something is saved ----- */

	/** wp_insert_post_empty_content: true stops the save. A protected post, or a type the AI may not write. */
	public static function refuse_save( $empty, $postarr ) {
		if ( $empty || ! is_array( $postarr ) || ! WPZOOM_AI_Scope::is_connector_request() ) {
			return $empty;
		}
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( $id ? self::is_protected( $id ) : false ) {
			return true;
		}
		$type = (string) ( $postarr['post_type'] ?? 'post' );
		return in_array( $type, WPZOOM_AI_Post_Types::BUILT_IN, true ) && ! WPZOOM_AI_Post_Types::may_write( $type ) ? true : $empty;
	}

	public static function refuse_trash( $trash, $post ) {
		if ( null !== $trash || ! $post || ! WPZOOM_AI_Scope::is_connector_request() ) {
			return $trash;
		}
		return self::is_protected( (int) $post->ID ) || ( ! self::may( 'trash' ) && self::is_content( $post->post_type ) ) ? false : $trash;
	}

	/** Custom fields hold a page's Elementor layout, SEO title and more. */
	public static function refuse_meta( $check, $post_id ) {
		return null === $check && self::protected_ids() && WPZOOM_AI_Scope::is_connector_request() && self::is_protected( (int) $post_id ) ? false : $check;
	}

	/* ----- for the AI and the screen ----- */

	/** @return string[] What the owner limited, in plain words, for the site overview. */
	public static function summary(): array {
		$out   = array();
		$words = array(
			'design'   => __( 'Design and theme settings: read only', 'wpzoom-ai-connect' ),
			'menus'    => __( 'Menus: read only', 'wpzoom-ai-connect' ),
			'identity' => __( 'Site title and tagline: not to be changed', 'wpzoom-ai-connect' ),
			'trash'    => __( 'Nothing may be deleted or moved to the trash', 'wpzoom-ai-connect' ),
		);
		foreach ( $words as $area => $text ) {
			if ( ! self::may( $area ) ) {
				$out[] = $text;
			}
		}
		foreach ( WPZOOM_AI_Post_Types::BUILT_IN as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && ! WPZOOM_AI_Post_Types::mode_allows( WPZOOM_AI_Post_Types::mode( $type ), false ) ) {
				$out[] = sprintf( /* translators: %s: content type, like Pages */ __( '%s: read only', 'wpzoom-ai-connect' ), $object->labels->name );
			}
		}
		$titles = array_filter( array_map( static function ( $id ) {
			return get_post( $id ) ? sprintf( '"%s" (%d)', get_the_title( $id ), $id ) : '';
		}, array_slice( self::protected_ids(), 0, 50 ) ) );
		if ( $titles ) {
			$out[] = sprintf( /* translators: %s: list of page titles with ids */ __( 'Protected, read only: %s', 'wpzoom-ai-connect' ), implode( ', ', $titles ) );
		}
		return $out;
	}

	/** Pages and posts by words in the title, for the picker. */
	public static function find( string $words ): array {
		$found = get_posts( array(
			's'                => $words,
			'search_columns'   => array( 'post_title' ),
			'post_type'        => self::protectable_types(),
			'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'   => 12,
			'orderby'          => 'modified',
			'suppress_filters' => false,
		) );
		return array_map( array( __CLASS__, 'row' ), $found );
	}

	/** @return array{id:int, title:string, type:string} */
	public static function row( WP_Post $post ): array {
		$type = get_post_type_object( $post->post_type );
		return array(
			'id'    => $post->ID,
			'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ?: sprintf( /* translators: %d: post id */ __( '(no title, %d)', 'wpzoom-ai-connect' ), $post->ID ),
			'type'  => $type ? $type->labels->singular_name : $post->post_type,
		);
	}
}
