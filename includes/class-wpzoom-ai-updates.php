<?php
/**
 * Available updates, and updating one theme or plugin, for an AI.
 *
 * Updates go through WordPress's own upgrader (Theme_Upgrader, Plugin_Upgrader), the same code as the Updates
 * screen, so premium WPZOOM themes and plugins update through their license channel like any other. WordPress
 * keeps a temporary backup of the old version during the update; this class adds what the Updates screen does in
 * a second browser request and what background updates do on their own: it reactivates an active plugin, checks
 * that the homepage still loads, and puts the old version back when the update broke the site.
 *
 * WordPress core itself is not updated here: that stays in Dashboard → Updates.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Updates {

	private static function load_admin(): void {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}

	/** Asks WordPress.org and the premium update channels again (they cache for up to 12 hours). */
	private static function refresh(): void {
		delete_site_transient( 'update_themes' );
		delete_site_transient( 'update_plugins' );
		wp_update_themes();
		wp_update_plugins();
		wp_version_check();
	}

	private static function source( string $package ): string {
		if ( '' === $package ) {
			return 'no download';
		}
		$host = (string) wp_parse_url( $package, PHP_URL_HOST );
		return false !== strpos( $host, 'wordpress.org' ) ? 'WordPress.org' : $host;
	}

	/** Why an update without a download package cannot be installed, in plain words. */
	private static function no_package_reason( string $type, string $name, string $author ): string {
		if ( 'theme' === $type && false !== stripos( $author, 'wpzoom' ) && class_exists( 'WPZOOM_AI_Diagnostics' ) ) {
			$license = WPZOOM_AI_Diagnostics::license_status();
			if ( empty( $license['license_valid'] ) ) {
				return sprintf( '%s updates need an active WPZOOM license on this site (status: %s). %s Activate or renew it at %s, then try again.', $name, $license['license'] ?? 'unknown', $license['meaning'] ?? '', $license['manage_url'] ?? 'the theme\'s License page' );
			}
		}
		return sprintf( 'The update for %s has no download, which usually means its license is missing or expired, or the vendor delivers updates elsewhere. Update it from Dashboard → Updates or the vendor\'s site.', $name );
	}

	/** Problems that block an update before it starts: requirements and file access. */
	private static function blockers( array $update ): array {
		$out = array();
		if ( ! empty( $update['requires_php'] ) && version_compare( PHP_VERSION, (string) $update['requires_php'], '<' ) ) {
			$out[] = sprintf( 'needs PHP %s, the site runs %s (ask the host to upgrade PHP first)', $update['requires_php'], PHP_VERSION );
		}
		if ( ! empty( $update['requires_wp'] ) && version_compare( get_bloginfo( 'version' ), (string) $update['requires_wp'], '<' ) ) {
			$out[] = sprintf( 'needs WordPress %s, the site runs %s (update WordPress first in Dashboard → Updates)', $update['requires_wp'], get_bloginfo( 'version' ) );
		}
		return $out;
	}

	/** @return array{0: array, 1: array} themes and plugins with the update data WordPress has. */
	private static function items(): array {
		$theme_updates  = get_site_transient( 'update_themes' );
		$plugin_updates = get_site_transient( 'update_plugins' );

		$themes = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$u        = isset( $theme_updates->response[ $stylesheet ] ) ? (array) $theme_updates->response[ $stylesheet ] : null;
			$update   = $u ? array(
				'new_version'  => (string) ( $u['new_version'] ?? '' ),
				'download'     => ! empty( $u['package'] ),
				'source'       => self::source( (string) ( $u['package'] ?? '' ) ),
				'requires_wp'  => (string) ( $u['requires'] ?? '' ),
				'requires_php' => (string) ( $u['requires_php'] ?? '' ),
			) : null;
			$themes[] = array(
				'type'    => 'theme',
				'slug'    => (string) $stylesheet,
				'name'    => $theme->get( 'Name' ),
				'author'  => wp_strip_all_tags( (string) $theme->get( 'Author' ) ),
				'version' => $theme->get( 'Version' ),
				'active'  => get_stylesheet() === $stylesheet,
				'parent'  => get_template() === $stylesheet && get_stylesheet() !== $stylesheet,
				'update'  => $update,
			);
		}

		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			$u        = isset( $plugin_updates->response[ $file ] ) ? (array) $plugin_updates->response[ $file ] : null;
			$update   = $u ? array(
				'new_version'  => (string) ( $u['new_version'] ?? '' ),
				'download'     => ! empty( $u['package'] ),
				'source'       => self::source( (string) ( $u['package'] ?? '' ) ),
				'requires_wp'  => (string) ( $u['requires'] ?? '' ),
				'requires_php' => (string) ( $u['requires_php'] ?? '' ),
			) : null;
			$plugins[] = array(
				'type'    => 'plugin',
				'slug'    => (string) $file,
				'name'    => (string) $data['Name'],
				'author'  => wp_strip_all_tags( (string) $data['Author'] ),
				'version' => (string) $data['Version'],
				'active'  => is_plugin_active( $file ),
				'update'  => $update,
			);
		}
		return array( $themes, $plugins );
	}

	/** wpzoom/list-updates */
	public static function all( array $in = array() ) {
		self::load_admin();
		if ( ! empty( $in['refresh'] ) ) {
			self::refresh();
		}
		list( $themes, $plugins ) = self::items();
		$all     = ! empty( $in['include_all'] );
		$pending = array();
		foreach ( array_merge( $themes, $plugins ) as $item ) {
			if ( ! $item['update'] && ! $all && ! ( 'theme' === $item['type'] && ( $item['active'] || $item['parent'] ) ) ) {
				continue;
			}
			if ( $item['update'] ) {
				$why = array();
				if ( ! $item['update']['download'] ) {
					$why[] = self::no_package_reason( $item['type'], $item['name'], $item['author'] );
				}
				$why = array_merge( $why, self::blockers( $item['update'] ) );
				if ( $why ) {
					$item['update']['blocked'] = implode( ' ', $why );
				}
			}
			unset( $item['author'] );
			$pending[] = $item;
		}

		$core   = get_core_updates( array( 'dismissed' => false ) );
		$latest = null;
		foreach ( (array) $core as $offer ) {
			if ( isset( $offer->response ) && 'upgrade' === $offer->response ) {
				$latest = $offer->current ?? $offer->version ?? null;
				break;
			}
		}
		$count = count( array_filter( $pending, static function ( $i ) { return ! empty( $i['update'] ); } ) );
		return array(
			'wordpress'       => array( 'version' => get_bloginfo( 'version' ), 'update' => $latest, 'note' => $latest ? 'WordPress itself is updated in Dashboard → Updates, not through this tool.' : 'Up to date.' ),
			'php'             => PHP_VERSION,
			'updates'         => $count,
			'items'           => $pending,
			'last_checked'    => ( $t = get_site_transient( 'update_plugins' ) ) && ! empty( $t->last_checked ) ? gmdate( 'Y-m-d H:i', (int) $t->last_checked ) . ' UTC' : 'unknown',
			'can_update'      => array( 'themes' => current_user_can( 'update_themes' ), 'plugins' => current_user_can( 'update_plugins' ) ),
			'note'            => $count ? 'Update one item at a time with wpzoom/update-item after the user confirms. Items with "blocked" cannot be updated until the reason is fixed.' : 'Everything listed is up to date. Pass refresh: true to ask the update servers again.',
		);
	}

	/** Loads the homepage the way a visitor does; false means it shows a fatal error. */
	private static function homepage_ok(): array {
		sleep( 2 ); // Let PHP's opcode cache see the new files before the loopback request, as core does.
		$url      = add_query_arg( 'wzai_update_check', (string) time(), home_url( '/' ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 30,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false, $url ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
				'headers'   => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'state' => 'unknown', 'detail' => 'The site could not load its own homepage to check: ' . $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code >= 500 || false !== stripos( $body, 'There has been a critical error' ) || preg_match( '#<b>(Fatal|Parse) error</b>#i', $body ) ) {
			return array( 'state' => 'broken', 'detail' => sprintf( 'The homepage answered %d with a PHP error after the update.', $code ) );
		}
		if ( $code >= 400 ) {
			return array( 'state' => 'unknown', 'detail' => sprintf( 'The homepage answered %d to the check (a login wall or firewall can do that).', $code ) );
		}
		return array( 'state' => 'ok', 'detail' => 'The homepage loads.' );
	}

	/** wpzoom/update-item */
	public static function update( array $in ) {
		self::load_admin();
		$type = (string) ( $in['type'] ?? '' );
		$slug = trim( (string) ( $in['slug'] ?? '' ) );
		if ( ! in_array( $type, array( 'theme', 'plugin' ), true ) || '' === $slug ) {
			return new WP_Error( 'wpzoom_update_input', 'Pass type ("theme" or "plugin") and slug from wpzoom/list-updates.' );
		}
		if ( ! current_user_can( 'theme' === $type ? 'update_themes' : 'update_plugins' ) ) {
			return new WP_Error( 'wpzoom_update_forbidden', 'This WordPress user may not update ' . $type . 's, or the site disallows updates from the dashboard (DISALLOW_FILE_MODS).' );
		}
		if ( 'direct' !== get_filesystem_method() && ! ( defined( 'FTP_HOST' ) && defined( 'FTP_USER' ) ) ) {
			return new WP_Error( 'wpzoom_update_filesystem', 'WordPress cannot write files directly on this server: updates there ask for FTP details. Update from Dashboard → Updates, or ask the host to allow direct file access.' );
		}

		self::refresh();
		list( $themes, $plugins ) = self::items();
		$pool = 'theme' === $type ? $themes : $plugins;
		$item = null;
		foreach ( $pool as $candidate ) {
			$base = 'plugin' === $type ? dirname( $candidate['slug'] ) : $candidate['slug'];
			if ( $candidate['slug'] === $slug || $base === $slug || ( 'plugin' === $type && basename( $candidate['slug'], '.php' ) === $slug ) ) {
				$item = $candidate;
				break;
			}
		}
		if ( ! $item ) {
			return new WP_Error( 'wpzoom_update_unknown', sprintf( 'No installed %s matches "%s". Use the slug from wpzoom/list-updates.', $type, $slug ) );
		}
		if ( ! $item['update'] ) {
			return array( 'updated' => false, 'name' => $item['name'], 'version' => $item['version'], 'note' => $item['name'] . ' is already at the latest version WordPress knows of.' );
		}
		if ( ! $item['update']['download'] ) {
			return new WP_Error( 'wpzoom_update_no_package', self::no_package_reason( $type, $item['name'], $item['author'] ) );
		}
		$blockers = self::blockers( $item['update'] );
		if ( $blockers ) {
			return new WP_Error( 'wpzoom_update_requirements', sprintf( '%s %s %s.', $item['name'], $item['update']['new_version'], implode( '; ', $blockers ) ) );
		}

		$file           = $item['slug'];
		$was_active     = 'plugin' === $type && is_plugin_active( $file );
		$network_active = 'plugin' === $type && is_multisite() && is_plugin_active_for_network( $file );
		$backup         = 'plugin' === $type
			? array( 'dir' => 'plugins', 'slug' => dirname( $file ), 'src' => WP_PLUGIN_DIR )
			: array( 'dir' => 'themes', 'slug' => $file, 'src' => get_theme_root( $file ) );

		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = 'plugin' === $type ? new Plugin_Upgrader( $skin ) : new Theme_Upgrader( $skin );
		ob_start();
		$result = $upgrader->upgrade( $file );
		ob_end_clean();

		if ( ! $result || is_wp_error( $result ) || $skin->get_errors()->has_errors() ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : ( $skin->get_errors()->has_errors() ? $skin->get_error_messages() : 'The upgrader reported a failure.' );
			if ( $was_active && ! is_plugin_active( $file ) ) {
				activate_plugin( $file, '', $network_active, true ); // The old version is back in place: keep it running.
			}
			return new WP_Error( 'wpzoom_update_failed', sprintf( 'Updating %s failed: %s Nothing changed; the previous version is still installed.', $item['name'], wp_strip_all_tags( (string) $message ) ) );
		}

		$rollback = static function ( string $why ) use ( $upgrader, $backup, $type, $file, $was_active, $network_active, $item ) {
			$restored = $upgrader->restore_temp_backup( array( $backup ) );
			if ( 'plugin' === $type ) {
				wp_clean_plugins_cache();
				if ( $was_active && ! is_plugin_active( $file ) ) {
					activate_plugin( $file, '', $network_active, true );
				}
			} else {
				wp_clean_themes_cache();
			}
			if ( is_wp_error( $restored ) ) {
				return new WP_Error( 'wpzoom_update_rollback_failed', sprintf( '%s %s broke the site (%s) and the previous version could not be restored: %s. Restore %s from a backup or reinstall it.', $item['name'], $item['update']['new_version'], $why, $restored->get_error_message(), $item['name'] ) );
			}
			return new WP_Error( 'wpzoom_update_rolled_back', sprintf( '%s %s broke the site (%s), so version %s was put back and the site works as before. Tell the user; the vendor may need to fix the update.', $item['name'], $item['update']['new_version'], $why, $item['version'] ) );
		};

		$reactivated = null;
		if ( $was_active ) {
			// A fatal error the reactivation cannot catch (a redeclared function, memory) still gets the old version back.
			$guard = true;
			register_shutdown_function(
				static function () use ( &$guard, $upgrader, $backup, $file ) {
					$error = error_get_last();
					if ( $guard && $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
						$upgrader->restore_temp_backup( array( $backup ) );
						$active = (array) get_option( 'active_plugins', array() );
						if ( ! in_array( $file, $active, true ) ) {
							$active[] = $file;
							update_option( 'active_plugins', $active );
						}
					}
				}
			);
			try {
				$reactivated = activate_plugin( $file, '', $network_active, true );
			} catch ( Throwable $e ) {
				$reactivated = new WP_Error( 'wpzoom_update_activation', $e->getMessage() );
			}
			$guard = false;
			if ( is_wp_error( $reactivated ) ) {
				return $rollback( 'it failed to activate: ' . $reactivated->get_error_message() );
			}
		}

		$health = self::homepage_ok();
		if ( 'broken' === $health['state'] ) {
			return $rollback( $health['detail'] );
		}

		if ( 'plugin' === $type ) {
			wp_clean_plugins_cache();
		} else {
			wp_clean_themes_cache();
		}
		return array(
			'updated'     => true,
			'type'        => $type,
			'name'        => $item['name'],
			'from'        => $item['version'],
			'to'          => $item['update']['new_version'],
			'active'      => 'plugin' === $type ? ( $was_active ? 'reactivated' : 'not active' ) : ( $item['active'] ? 'active theme' : 'not the active theme' ),
			'site_check'  => $health,
			'note'        => 'unknown' === $health['state'] ? 'Updated, but the homepage check could not run; ask the user to look at the site.' : 'Updated and the homepage still loads.',
		);
	}

	/** For the checkup: updates WordPress already knows about for what the site actually runs (no network calls). */
	public static function outdated(): array {
		self::load_admin();
		list( $themes, $plugins ) = self::items();
		$out = array();
		foreach ( array_merge( $themes, $plugins ) as $item ) {
			$used = 'theme' === $item['type'] ? ( $item['active'] || $item['parent'] ) : $item['active'];
			if ( $used && $item['update'] ) {
				$out[] = sprintf( '%s %s → %s%s', $item['name'], $item['version'], $item['update']['new_version'], $item['update']['download'] ? '' : ' (needs a license)' );
			}
		}
		return $out;
	}
}
