<?php
/**
 * One-click install of the WPZOOM AI Custom Features add-on from the site owner's WPZOOM AI account page.
 *
 * The owner clicks Install on mcp.wpzoom.com; the connector, acting for them as a management service, runs
 * wpzoom/install-addon here. It installs and activates exactly one plugin, wpzoom-ai-features, only from the
 * connector's own download address, only when the downloaded file has the SHA-256 the connector sends. The
 * connector never offers this ability to an AI.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Addon {

	const SLUG    = 'wpzoom-ai-features';
	const FILE    = 'wpzoom-ai-features/wpzoom-ai-features.php';
	const ABILITY = 'wpzoom/install-addon';

	/** Where the add-on may come from: the WPZOOM connector (WPZOOM_AI_CONNECT_ADDON_ORIGIN for a local copy of it). */
	private static function origin(): string {
		return defined( 'WPZOOM_AI_CONNECT_ADDON_ORIGIN' ) ? untrailingslashit( (string) WPZOOM_AI_CONNECT_ADDON_ORIGIN ) : 'https://mcp.wpzoom.com';
	}

	public static function status(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
		return array(
			'installed' => isset( $plugins[ self::FILE ] ),
			'active'    => is_plugin_active( self::FILE ),
			'version'   => $plugins[ self::FILE ]['Version'] ?? null,
		);
	}

	/** @return array|WP_Error */
	public static function install( array $in ) {
		$url    = esc_url_raw( (string) ( $in['url'] ?? '' ), array( 'https', 'http' ) );
		$sha256 = strtolower( (string) ( $in['sha256'] ?? '' ) );
		if ( 0 !== strpos( $url, self::origin() . '/addon/' ) || ! preg_match( '/^[0-9a-f]{64}$/', $sha256 ) ) {
			return new WP_Error( 'source', __( 'The add-on can only come from the WPZOOM connector, with its checksum.', 'wpzoom-ai-connect' ) );
		}
		if ( ! wp_is_file_mod_allowed( 'wpzoom_ai_connect_addon' ) ) {
			return new WP_Error( 'file_mods', __( 'This site does not allow installing plugins (DISALLOW_FILE_MODS).', 'wpzoom-ai-connect' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) ) {
			return new WP_Error( 'filesystem', __( 'This host asks for FTP details to install plugins, so the add-on must be installed in WordPress admin (Plugins → Add New → Upload).', 'wpzoom-ai-connect' ) );
		}
		// A local copy of the connector (WPZOOM_AI_CONNECT_ADDON_ORIGIN) runs on localhost and an unusual port, which
		// WordPress's safe downloads refuse; allow exactly that host and port, for this download only.
		$local = defined( 'WPZOOM_AI_CONNECT_ADDON_ORIGIN' ) ? wp_parse_url( self::origin() ) : null;
		$host  = static function ( $external, $h ) use ( $local ) {
			return $local && $h === $local['host'] ? true : $external;
		};
		$ports = static function ( $allowed ) use ( $local ) {
			return $local && ! empty( $local['port'] ) ? array_merge( (array) $allowed, array( (int) $local['port'] ) ) : $allowed;
		};
		add_filter( 'http_request_host_is_external', $host, 10, 2 );
		add_filter( 'http_allowed_safe_ports', $ports );
		$zip = download_url( $url, 60 );
		remove_filter( 'http_request_host_is_external', $host, 10 );
		remove_filter( 'http_allowed_safe_ports', $ports );
		if ( is_wp_error( $zip ) ) {
			return $zip;
		}
		if ( ! hash_equals( $sha256, (string) hash_file( 'sha256', $zip ) ) ) {
			wp_delete_file( $zip );
			return new WP_Error( 'checksum', __( 'The downloaded add-on did not match its checksum, so it was not installed.', 'wpzoom-ai-connect' ) );
		}
		WP_Filesystem();
		$upgrader = new Plugin_Upgrader( new WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( $zip, array( 'overwrite_package' => true ) );
		wp_delete_file( $zip );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			$errors = $upgrader->skin->get_errors();
			return is_wp_error( $errors ) && $errors->has_errors() ? $errors : new WP_Error( 'install', __( 'WordPress could not install the add-on.', 'wpzoom-ai-connect' ) );
		}
		wp_clean_plugins_cache();
		$activated = activate_plugin( self::FILE );
		if ( is_wp_error( $activated ) ) {
			return $activated;
		}
		return array_merge( array( 'installed' => true ), self::status() );
	}
}

add_action(
	'wp_abilities_api_init',
	static function () {
		wp_register_ability( WPZOOM_AI_Addon::ABILITY, array(
			'label'               => __( 'Install the Custom Features add-on', 'wpzoom-ai-connect' ),
			'description'         => __( 'Installs and activates the WPZOOM AI Custom Features add-on from the WPZOOM connector when the site owner clicks Install on their account page. Not for AI use.', 'wpzoom-ai-connect' ),
			'category'            => 'wpzoom',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array( 'url' => array( 'type' => 'string' ), 'sha256' => array( 'type' => 'string' ) ),
				'required'             => array( 'url', 'sha256' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
			'execute_callback'    => static function ( $in ) {
				return WPZOOM_AI_Addon::install( (array) $in );
			},
			'permission_callback' => static function () {
				return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
			},
			'meta'                => array(
				'public'       => true,
				'show_in_rest' => true,
				'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
				'mcp'          => array( 'public' => false ),
			),
		) );
	}
);
