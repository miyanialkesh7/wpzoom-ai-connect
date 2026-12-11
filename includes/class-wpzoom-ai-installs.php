<?php
/**
 * Finding plugins on WordPress.org, and installing one when the site owner allows it.
 *
 * Installing is off until the site owner switches on "Let your AI install plugins" on the AI Connect screen
 * (option wpzoom_ai_connect_allow_installs); until then the WPZOOM AI Connect connection is refused the
 * install_plugins and activate_plugins capabilities (WPZOOM_AI_Scope), and while it is on it has them only during
 * wpzoom/install-plugin. A plugin comes from the WordPress.org directory by its slug, never from a link or a file,
 * through WordPress's own Plugin_Upgrader. After activating it the homepage is loaded, and a plugin that breaks the
 * site is deactivated. Plugins made to run code or manage files are refused, because the connection may not do
 * either. Nothing is ever deleted, and themes are never installed or switched.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Installs {

	/** Option the site owner uses to let the WPZOOM AI Connect connection install plugins. Off by default. */
	const OPTION = 'wpzoom_ai_connect_allow_installs';

	const ABILITY = 'wpzoom/install-plugin';

	/** Plugins whose purpose is running code, managing files or opening another remote way in: the owner installs those. */
	const REFUSED = array(
		'code-snippets',
		'insert-headers-and-footers',
		'insert-php-code-snippet',
		'php-everywhere',
		'post-snippets',
		'woody-ad-snippets',
		'fluent-snippets',
		'easy-code-manager',
		'simple-custom-css-and-js',
		'wp-console',
		'wpide',
		'wp-crontrol',
		'wp-file-manager',
		'file-manager',
		'file-manager-advanced',
		'filester',
		'filebird-document-library',
		'wp-phpmyadmin-extension',
		'wp-adminer',
		'ari-adminer',
		'pexlechris-adminer',
		'sql-buddy',
		'vibe-ai',
		'easy-mcp-ai',
		'royal-mcp',
		'ai-engine',
		'wp-remote-users-sync',
	);

	/** Whether the connection may install plugins on this site. */
	public static function allowed_for_connection(): bool {
		return '1' === (string) get_option( self::OPTION, '0' );
	}

	/** What the AI should tell the user when installing plugins is switched off. */
	public static function off_message(): string {
		return sprintf(
			/* translators: %s: URL of the AI Connect settings screen */
			__( 'Installing plugins is switched off on this site. The site owner can switch on "Let your AI install plugins" on the AI Connect screen (%s), or install the plugin in Plugins → Add New.', 'wpzoom-ai-connect' ),
			admin_url( 'admin.php?page=wpzoom-ai-connect&tab=settings#wzai-installs' ) // The admin class is not loaded on REST requests.
		);
	}

	/** Whether the AI may not install this plugin, whatever the switch says. */
	private static function refused( string $slug ): bool {
		return in_array( $slug, self::REFUSED, true );
	}

	private static function load_admin(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	}

	/** The main file of an installed plugin by its WordPress.org slug (its folder name), or null. */
	private static function file_of( string $slug ): ?string {
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( dirname( $file ) === $slug ) {
				return $file;
			}
		}
		return null;
	}

	private static function plain( $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** What someone choosing a plugin wants to know about it. */
	private static function summary( array $p ): array {
		$slug = (string) ( $p['slug'] ?? '' );
		$file = self::file_of( $slug );
		$out  = array(
			'slug'            => $slug,
			'name'            => self::plain( $p['name'] ?? '' ),
			'author'          => self::plain( $p['author'] ?? '' ),
			'description'     => self::plain( $p['short_description'] ?? '' ),
			'active_installs' => (int) ( $p['active_installs'] ?? 0 ),
			'rating'          => isset( $p['rating'] ) ? round( (float) $p['rating'] / 20, 1 ) . '/5 (' . (int) ( $p['num_ratings'] ?? 0 ) . ')' : '',
			'last_updated'    => substr( (string) ( $p['last_updated'] ?? '' ), 0, 10 ),
			'tested_up_to'    => (string) ( $p['tested'] ?? '' ),
			'url'             => 'https://wordpress.org/plugins/' . $slug . '/',
			'installed'       => null !== $file,
			'active'          => null !== $file && is_plugin_active( $file ),
		);
		if ( self::refused( $slug ) ) {
			$out['not_by_ai'] = __( 'This plugin runs code, manages files or gives remote access, so the site owner installs it in Plugins → Add New.', 'wpzoom-ai-connect' );
		}
		return $out;
	}

	/** wpzoom/find-plugins */
	public static function find( array $in ) {
		self::load_admin();
		$result = plugins_api(
			'query_plugins',
			array(
				'search'   => substr( trim( (string) ( $in['search'] ?? '' ) ), 0, 100 ),
				'per_page' => 6,
				'fields'   => array( 'icons' => false, 'description' => false, 'short_description' => true, 'active_installs' => true, 'last_updated' => true ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'plugins'        => array_map(
				static function ( $p ) {
					return self::summary( (array) $p );
				},
				array_values( (array) $result->plugins )
			),
			'ai_can_install' => self::allowed_for_connection(),
			'note'           => self::allowed_for_connection()
				? __( 'Recommend one, say who makes it, and install it with wpzoom/install-plugin only after the user agrees to that plugin. Prefer a plugin that is already installed.', 'wpzoom-ai-connect' )
				: self::off_message(),
		);
	}

	/** wpzoom/install-plugin: one WordPress.org plugin, deactivated again if it breaks the site. */
	public static function install( array $in ) {
		$slug = strtolower( trim( (string) ( $in['slug'] ?? '' ) ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $slug ) ) {
			return new WP_Error( 'wpzoom_install_slug', __( 'Pass the plugin\'s WordPress.org slug, e.g. "wpzoom-forms". Plugins are installed only from WordPress.org, not from links or files.', 'wpzoom-ai-connect' ), array( 'status' => 400 ) );
		}
		if ( WPZOOM_AI_Scope::is_connector_request() && ! self::allowed_for_connection() ) {
			return new WP_Error( 'wpzoom_installs_off', self::off_message(), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'wpzoom_install_forbidden', __( 'This WordPress user may not install plugins, or the site does not allow it (DISALLOW_FILE_MODS).', 'wpzoom-ai-connect' ), array( 'status' => 403 ) );
		}
		if ( self::refused( $slug ) ) {
			return new WP_Error( 'wpzoom_install_refused', __( 'The AI may not install this plugin, because it runs code, manages files or gives remote access. The site owner can install it in Plugins → Add New.', 'wpzoom-ai-connect' ), array( 'status' => 403 ) );
		}

		self::load_admin();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$info = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false, 'short_description' => true, 'active_installs' => true ) ) );
		if ( is_wp_error( $info ) ) {
			/* translators: 1: plugin slug, 2: error message */
			return new WP_Error( 'wpzoom_install_unknown', sprintf( __( 'WordPress.org has no plugin "%1$s" to install (%2$s). Find its slug with wpzoom/find-plugins.', 'wpzoom-ai-connect' ), $slug, $info->get_error_message() ), array( 'status' => 400 ) );
		}
		$name = self::plain( $info->name ?? $slug );
		$file = self::file_of( $slug );
		if ( $file && is_plugin_active( $file ) ) {
			/* translators: %s: plugin name */
			return array( 'installed' => true, 'active' => true, 'changed' => false, 'name' => $name, 'note' => sprintf( __( '%s is already installed and active.', 'wpzoom-ai-connect' ), $name ) );
		}

		$package = (string) ( $info->download_link ?? '' );
		if ( ! $file && ( 'https' !== wp_parse_url( $package, PHP_URL_SCHEME ) || 'downloads.wordpress.org' !== wp_parse_url( $package, PHP_URL_HOST ) ) ) {
			return new WP_Error( 'wpzoom_install_source', __( 'WordPress.org gives no download for this plugin, so it was not installed.', 'wpzoom-ai-connect' ), array( 'status' => 409 ) );
		}
		$blockers = WPZOOM_AI_Updates::blockers( array( 'requires_php' => $info->requires_php ?? '', 'requires_wp' => $info->requires ?? '' ) );
		if ( $blockers ) {
			return new WP_Error( 'wpzoom_install_requirements', sprintf( '%s %s.', $name, implode( '; ', $blockers ) ), array( 'status' => 409 ) );
		}
		$missing = array_filter(
			(array) ( $info->requires_plugins ?? array() ),
			static function ( $needed ) {
				$needed_file = self::file_of( (string) $needed );
				return ! $needed_file || ! is_plugin_active( $needed_file );
			}
		);
		if ( $missing ) {
			/* translators: 1: plugin name, 2: plugin slugs */
			return new WP_Error( 'wpzoom_install_dependencies', sprintf( __( '%1$s needs these plugins active first: %2$s. Ask the user, then install them one by one.', 'wpzoom-ai-connect' ), $name, implode( ', ', $missing ) ), array( 'status' => 409 ) );
		}
		if ( ! $file && 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) && ! ( defined( 'FTP_HOST' ) && defined( 'FTP_USER' ) ) ) {
			return new WP_Error( 'wpzoom_install_filesystem', __( 'This host asks for FTP details to install plugins, so install it in Plugins → Add New.', 'wpzoom-ai-connect' ), array( 'status' => 409 ) );
		}

		// Shares the updates lock: an install and an update would both touch the plugins folder.
		if ( ! WP_Upgrader::create_lock( WPZOOM_AI_Updates::LOCK, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'wpzoom_install_busy', __( 'Another install or update is running on this site. Wait for it to finish, then try again, one at a time.', 'wpzoom-ai-connect' ), array( 'status' => 409 ) );
		}
		// Runs also when the new plugin's code ends the request, so the lock does not stay behind.
		register_shutdown_function( array( 'WP_Upgrader', 'release_lock' ), WPZOOM_AI_Updates::LOCK );
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- a large plugin can outlast a 30-second limit; core's own installer raises it too.
		}
		try {
			return self::run( $slug, $name, $file, $package );
		} finally {
			WP_Upgrader::release_lock( WPZOOM_AI_Updates::LOCK );
		}
	}

	/** @return array|WP_Error */
	private static function run( string $slug, string $name, ?string $file, string $package ) {
		$before = WPZOOM_AI_Updates::homepage_ok();
		if ( 'broken' === $before['state'] ) {
			return new WP_Error( 'wpzoom_install_site_broken', __( 'The homepage already shows a PHP error, so nothing was installed. Fix that first.', 'wpzoom-ai-connect' ), array( 'status' => 409 ) );
		}

		$fresh = ! $file;
		if ( $fresh ) {
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			ob_start();
			$result = $upgrader->install( $package );
			ob_end_clean();
			if ( ! $result || is_wp_error( $result ) ) {
				/* translators: 1: plugin name, 2: error message */
				return new WP_Error( 'wpzoom_install_failed', sprintf( __( 'Installing %1$s failed: %2$s', 'wpzoom-ai-connect' ), $name, WPZOOM_AI_Updates::failure_text( $result ? $result : __( 'The installer reported a failure.', 'wpzoom-ai-connect' ), $skin ) ) );
			}
			wp_clean_plugins_cache();
			$file = self::file_of( $slug );
			if ( ! $file ) {
				/* translators: %s: plugin name */
				return new WP_Error( 'wpzoom_install_failed', sprintf( __( '%s was installed but its main file was not found. Look at the Plugins screen.', 'wpzoom-ai-connect' ), $name ) );
			}
		}

		ob_start();
		$activated = activate_plugin( $file );
		ob_end_clean();
		// "unexpected_output" only means the plugin printed something; WordPress has activated it by then.
		if ( is_wp_error( $activated ) && ! is_plugin_active( $file ) ) {
			/* translators: 1: plugin name, 2: error message */
			return new WP_Error( 'wpzoom_install_activation', sprintf( __( '%1$s is installed but could not be activated: %2$s', 'wpzoom-ai-connect' ), $name, self::plain( $activated->get_error_message() ) ) );
		}

		$health = WPZOOM_AI_Updates::homepage_ok();
		if ( 'broken' === $health['state'] ) {
			deactivate_plugins( $file );
			/* translators: 1: plugin name */
			return new WP_Error( 'wpzoom_install_undone', sprintf( __( '%1$s broke the homepage, so it was deactivated and the site works as before. It is still on the Plugins screen, where the user can delete it.', 'wpzoom-ai-connect' ), $name ) );
		}
		$data = get_plugins();
		return array(
			'installed'  => true,
			'active'     => true,
			'changed'    => true,
			'name'       => $name,
			'slug'       => $slug,
			'version'    => (string) ( $data[ $file ]['Version'] ?? '' ),
			'action'     => $fresh ? 'installed and activated' : 'activated',
			'site_check' => $health,
			'note'       => 'unknown' === $health['state']
				? __( 'Active, but the homepage check could not run: ask the user to look at the site. They can deactivate it on the Plugins screen.', 'wpzoom-ai-connect' )
				: __( 'Active, and the homepage still loads. The user can deactivate it on the Plugins screen. Many plugins still need setting up in WordPress.', 'wpzoom-ai-connect' ),
		);
	}
}
