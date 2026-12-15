<?php
/**
 * Deleting through the connection: a post, page or other content goes to the trash and comes back whole.
 *
 * The connection may move content to the trash, where it stays until WordPress empties it. It can never delete it for
 * good. The connector's undo sets the old status again through the REST API; WordPress brings back the address itself,
 * and this brings back the comments, which WordPress does only for its own "Restore" link.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Trash {

	/** Post types that have no trash and belong to the connection's own work: undoing an upload, a menu link, a template. */
	const NO_TRASH = array( 'attachment', 'nav_menu_item', 'wp_template', 'wp_template_part', 'revision' );

	public static function init() {
		add_filter( 'pre_delete_post', array( __CLASS__, 'refuse_delete' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'refuse_rest_delete' ), 11, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'restore' ), 10, 3 );
	}

	/** Refuses a permanent delete with a message, before the REST API tries it. */
	public static function refuse_rest_delete( $result, $server, $request ) {
		if ( null !== $result || 'DELETE' !== $request->get_method() || ! rest_sanitize_boolean( $request->get_param( 'force' ) ) || ! WPZOOM_AI_Scope::is_connector_request() ) {
			return $result;
		}
		$post = preg_match( '#/(\d+)/?$#', $request->get_route(), $m ) ? get_post( (int) $m[1] ) : null;
		// The number may be a term's or a comment's: only a route of the post's own type is a post.
		$route = $post ? rest_get_route_for_post( $post ) : '';
		if ( '' === $route || in_array( $post->post_type, self::NO_TRASH, true ) || untrailingslashit( $request->get_route() ) !== $route ) {
			return $result;
		}
		return new WP_Error( 'wpzoom_ai_connect_no_delete', __( 'The WPZOOM AI Connect connection can move content to the trash, but never deletes it for good. The site owner can do that in WordPress.', 'wpzoom-ai-connect' ), array( 'status' => 403 ) );
	}

	/** The same rule for any other way to wp_delete_post (an ability, a site whose trash is switched off). */
	public static function refuse_delete( $delete, $post, $force ) {
		if ( null !== $delete || ! $post || in_array( $post->post_type, self::NO_TRASH, true ) || ! WPZOOM_AI_Scope::is_connector_request() ) {
			return $delete;
		}
		$public = get_post_type_object( $post->post_type );
		return $public && $public->public ? false : $delete;
	}

	/** Content the connection takes out of the trash gets its comments back. */
	public static function restore( $new_status, $old_status, $post ) {
		if ( 'trash' !== $old_status || 'trash' === $new_status || ! WPZOOM_AI_Scope::is_connector_request() ) {
			return;
		}
		wp_untrash_post_comments( $post->ID );
		delete_post_meta( $post->ID, '_wp_trash_meta_status' );
		delete_post_meta( $post->ID, '_wp_trash_meta_time' );
	}
}
