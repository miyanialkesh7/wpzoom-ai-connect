<?php
/**
 * AI Connect → the welcome screen: pick your AI, connect this site in one click, learn what to say.
 * The plugin has no settings of its own; this page is onboarding plus status, written for site owners,
 * with the technical details folded away under "For developers".
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Admin {

	const CONNECTOR_ORIGIN = 'https://mcp.wpzoom.com';
	const CONNECTOR_URL    = 'https://mcp.wpzoom.com/mcp';
	/** The application-password name the connector creates; how we recognise a connection. */
	const APP_NAME = 'WPZOOM AI Connect';
	const PAGE     = 'wpzoom-ai-connect';
	const TRANSIENT_ACTIVATED = 'wpzoom_ai_connect_activated';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_post_wpzoom_ai_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPZOOM_AI_CONNECT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public static function add_page(): void {
		add_menu_page(
			__( 'AI Connect', 'wpzoom-ai-connect' ),
			__( 'AI Connect', 'wpzoom-ai-connect' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M9 1.5l1.9 4.9 4.9 1.9-4.9 1.9L9 15.1 7.1 10.2 2.2 8.3l4.9-1.9z"/><path fill="black" d="M15.3 12.2l.9 2.3 2.3.9-2.3.9-.9 2.3-.9-2.3-2.3-.9 2.3-.9z"/></svg>' ),
			59
		);
	}

	/** Old Settings-menu links and the post-activation redirect both land on the welcome screen. */
	public static function maybe_redirect(): void {
		global $pagenow;
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::PAGE === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( get_transient( self::TRANSIENT_ACTIVATED ) ) {
			delete_transient( self::TRANSIENT_ACTIVATED );
			if ( ! isset( $_GET['activate-multi'] ) && ! is_network_admin() && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( self::url( array( 'welcome' => 1 ) ) );
				exit;
			}
		}
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Get started', 'wpzoom-ai-connect' ) . '</a>' );
		return $links;
	}

	public static function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpzoom-ai-admin', plugins_url( 'assets/admin/wpzoom-ai.css', WPZOOM_AI_CONNECT_FILE ), array(), WPZOOM_AI_CONNECT_VERSION );
		wp_enqueue_script( 'wpzoom-ai-admin', plugins_url( 'assets/admin/wpzoom-ai.js', WPZOOM_AI_CONNECT_FILE ), array(), WPZOOM_AI_CONNECT_VERSION, true );
		wp_localize_script( 'wpzoom-ai-admin', 'wzaiL10n', array(
			'copied' => __( 'Copied', 'wpzoom-ai-connect' ),
			'copy'   => __( 'Copy', 'wpzoom-ai-connect' ),
			'open_claude'  => __( 'Open Claude', 'wpzoom-ai-connect' ),
			'open_chatgpt' => __( 'Open ChatGPT', 'wpzoom-ai-connect' ),
			'open_other'   => __( 'Open your AI app', 'wpzoom-ai-connect' ),
		) );
	}

	/* ---------- connections (application passwords named after the plugin) ---------- */

	/**
	 * Every "WPZOOM AI Connect" application password on the site, with its user.
	 *
	 * @return array<int, array{user_id:int, user:string, uuid:string, created:int, last_used:int}>
	 */
	private static function connections(): array {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return array();
		}
		$out   = array();
		$users = get_users( array(
			'meta_key' => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'fields'   => array( 'ID', 'display_name' ),
			'number'   => 200,
		) );
		foreach ( $users as $user ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user->ID ) as $password ) {
				if ( 0 !== strcasecmp( (string) ( $password['name'] ?? '' ), self::APP_NAME ) ) {
					continue;
				}
				$out[] = array(
					'user_id'   => (int) $user->ID,
					'user'      => $user->display_name,
					'uuid'      => (string) $password['uuid'],
					'created'   => (int) ( $password['created'] ?? 0 ),
					'last_used' => (int) ( $password['last_used'] ?? 0 ),
				);
			}
		}
		usort( $out, static function ( $a, $b ) { return $b['last_used'] <=> $a['last_used'] ?: $b['created'] <=> $a['created']; } );
		return $out;
	}

	public static function handle_disconnect(): void {
		check_admin_referer( 'wpzoom_ai_disconnect' );
		$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$uuid    = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
		if ( ! $user_id || ! $uuid || ! current_user_can( 'manage_options' ) || ( get_current_user_id() !== $user_id && ! current_user_can( 'edit_user', $user_id ) ) ) {
			wp_die( esc_html__( 'You are not allowed to remove this connection.', 'wpzoom-ai-connect' ) );
		}
		$password = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( $password && 0 === strcasecmp( (string) $password['name'], self::APP_NAME ) ) {
			WP_Application_Passwords::delete_application_password( $user_id, $uuid );
		}
		wp_safe_redirect( self::url( array( 'wzai_disconnected' => 1 ) ) );
		exit;
	}

	/* ---------- what this site can do ---------- */

	private static function abilities(): array {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$out = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( 0 !== strpos( $ability->get_name(), 'wpzoom/' ) ) {
				continue;
			}
			$annotations = $ability->get_meta_item( 'annotations' );
			$out[]       = array(
				'name'        => $ability->get_name(),
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'readonly'    => is_array( $annotations ) && ! empty( $annotations['readonly'] ),
			);
		}
		return $out;
	}

	private static function is_local( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) || preg_match( '/\.(localhost|test|local)$/', $host );
	}

	/** Everything the screen needs, computed once. */
	private static function state(): array {
		$theme    = wp_get_theme();
		$home     = home_url( '/' );
		$https    = 0 === strpos( $home, 'https://' ) || self::is_local( $home );
		$app_pw   = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		$theme_ok = class_exists( 'WPZOOM_AI_Theme_Settings' ) && WPZOOM_AI_Theme_Settings::is_available();

		$settings_total = 0;
		if ( $theme_ok ) {
			try {
				$all            = WPZOOM_AI_Theme_Settings::all( array( 'include_values' => false ) );
				$settings_total = (int) ( $all['total'] ?? 0 );
			} catch ( Throwable $e ) {
				$settings_total = 0;
			}
		}
		$patterns = class_exists( 'WPZOOM_AI_Patterns' ) ? count( WPZOOM_AI_Patterns::all() ) : 0;
		$starter  = class_exists( 'WPZOOM_AI_Starter_Sites' ) && WPZOOM_AI_Starter_Sites::available();
		$demos    = $starter ? WPZOOM_AI_Starter_Sites::demo_count() : 0;
		$imported = (string) get_option( 'inspiro_starter_sites_imported_demo_id', '' );
		$content  = array(
			'forms'     => class_exists( 'WPZOOM_AI_Content' ) && WPZOOM_AI_Content::has_forms(),
			'portfolio' => class_exists( 'WPZOOM_AI_Content' ) && WPZOOM_AI_Content::has_portfolio(),
			'recipes'   => class_exists( 'WPZOOM_AI_Content' ) && WPZOOM_AI_Content::has_recipes(),
		);
		$diagnosis = array( 'summary' => array( 'warnings' => 0, 'verdict' => '' ), 'checks' => array() );
		if ( class_exists( 'WPZOOM_AI_Diagnostics' ) ) {
			try {
				$diagnosis = WPZOOM_AI_Diagnostics::diagnose();
			} catch ( Throwable $e ) {
				// The page must render even if a check throws.
			}
		}
		$other = array();
		foreach ( array( 'vibe-ai/vibe-ai.php' => 'WPVibe', 'easy-mcp-ai/easy-mcp-ai.php' => 'Easy MCP AI', 'mcp-adapter/mcp-adapter.php' => 'MCP Adapter' ) as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$other[] = $name;
			}
		}

		return array(
			'has_api'        => function_exists( 'wp_register_ability' ),
			'https'          => $https,
			'app_passwords'  => $app_pw,
			'can_connect'    => $https && $app_pw,
			'theme'          => $theme,
			'theme_ok'       => $theme_ok,
			'settings_total' => $settings_total,
			'patterns'       => $patterns,
			'starter'        => $starter,
			'demos'          => $demos,
			'imported'       => $imported,
			'content'        => $content,
			'diagnosis'      => $diagnosis,
			'other'          => $other,
			'connections'    => self::connections(),
			'abilities'      => self::abilities(),
			'site_label'     => preg_replace( '#^https?://#', '', untrailingslashit( $home ) ),
			'connect_url'    => add_query_arg( array( 'site_url' => untrailingslashit( home_url() ), 'return' => self::url() ), self::CONNECTOR_ORIGIN . '/connect' ),
		);
	}

	/** Prompts worth trying on this particular site. */
	private static function prompts( array $s ): array {
		$prompts   = array( __( 'Show me my site overview', 'wpzoom-ai-connect' ) );
		$prompts[] = $s['diagnosis']['summary']['warnings'] > 0
			? __( 'Run a checkup of my site and fix what you can', 'wpzoom-ai-connect' )
			: __( 'Run a checkup of my site', 'wpzoom-ai-connect' );
		if ( $s['starter'] && ! $s['imported'] ) {
			$prompts[] = __( 'Show me the starter sites and import the one that fits a photography studio', 'wpzoom-ai-connect' );
		}
		if ( $s['theme_ok'] ) {
			$prompts[] = __( 'Switch my site to a darker color palette', 'wpzoom-ai-connect' );
		}
		if ( $s['patterns'] ) {
			$prompts[] = __( 'Create an About page with a team section and a contact form', 'wpzoom-ai-connect' );
		}
		if ( $s['content']['forms'] ) {
			$prompts[] = __( 'Create a contact form with name, email, budget and message', 'wpzoom-ai-connect' );
		}
		if ( $s['content']['portfolio'] ) {
			$prompts[] = __( 'Add a portfolio item for my latest project', 'wpzoom-ai-connect' );
		}
		if ( $s['content']['recipes'] ) {
			$prompts[] = __( 'Create a recipe post for banana bread with a recipe card', 'wpzoom-ai-connect' );
		}
		return array_slice( $prompts, 0, 5 );
	}

	/* ---------- markup helpers ---------- */

	private static function icon( string $name ): string {
		$paths = array(
			'spark'    => '<path d="M12 2l2.4 5.6L20 10l-5.6 2.4L12 18l-2.4-5.6L4 10l5.6-2.4z"/>',
			'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5h10"/>',
			'check'    => '<path d="M5 12l5 5L20 7"/>',
			'warn'     => '<path d="M12 5v9M12 18h.01"/>',
			'info'     => '<path d="M12 8h.01M12 11v6"/>',
			'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'claude'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8M12 8v8"/>',
			'chatgpt'  => '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M8 12h8"/>',
			'terminal' => '<path d="M4 17l6-5-6-5M12 19h8"/>',
			'home'     => '<path d="M4 11l8-7 8 7v9H4z"/><path d="M10 20v-6h4v6"/>',
			'palette'  => '<circle cx="12" cy="12" r="9"/><circle cx="8.5" cy="10" r="1.2"/><circle cx="12" cy="7.5" r="1.2"/><circle cx="15.5" cy="10" r="1.2"/>',
			'layout'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/>',
			'wand'     => '<path d="M5 19l4-4M14 4l6 6-9 9H5v-6z"/>',
			'form'     => '<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M8 10h8M8 14h5"/>',
			'shield'   => '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/>',
			'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
			'code'     => '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4"/>',
			'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
			'brush'    => '<path d="M14 4l6 6-8 8H6v-6z"/><path d="M4 20l2-2"/>',
			'grid'     => '<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>',
			'chevron'  => '<path d="M9 6l6 6-6 6"/>',
		);
		$bold  = in_array( $name, array( 'check', 'warn', 'info' ), true );
		$width = $bold ? 3 : ( in_array( $name, array( 'copy', 'chevron', 'arrow', 'claude', 'chatgpt', 'terminal' ), true ) ? 2 : 1.6 );
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	private static function copy_field( string $value ): string {
		return '<span class="wzai-copy"><span class="wzai-copy__text">' . esc_html( $value ) . '</span><button type="button" class="wzai-btn wzai-btn--ghost wzai-btn--sm" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'wpzoom-ai-connect' ) . '</button></span>';
	}

	private static function notice( string $type, string $html ): void {
		$icon = array( 'ok' => 'check', 'warn' => 'warn', 'info' => 'info' )[ $type ] ?? 'info';
		echo '<div class="wzai-notice wzai-notice--' . esc_attr( $type ) . '" role="status">' . self::icon( $icon ) . '<div>' . $html . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape.
	}

	/** One "Customize & Configure"-style card. $actions: list of [label, url, primary?, external?]. */
	private static function card( string $icon, string $title, string $about, array $actions = array(), string $extra_class = '', string $badge = '' ): void {
		?>
		<div class="wzai-card <?php echo esc_attr( $extra_class ); ?>">
			<h3 class="wzai-card__title"><?php echo self::icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( $title ); ?><?php echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></h3>
			<p class="wzai-card__about"><?php echo esc_html( $about ); ?></p>
			<?php if ( $actions ) : ?>
				<div class="wzai-card__actions">
					<?php foreach ( $actions as $action ) : ?>
						<a class="wzai-btn <?php echo ! empty( $action[2] ) ? 'wzai-btn--primary' : 'wzai-btn--secondary'; ?>" href="<?php echo esc_url( $action[1] ); ?>"<?php echo ! empty( $action[3] ) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $action[0] ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- the screen ---------- */

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s          = self::state();
		$connected  = ! empty( $s['connections'] );
		$just_done  = isset( $_GET['wzai_connected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$just_gone  = isset( $_GET['wzai_disconnected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prompts    = self::prompts( $s );
		$warnings   = array_values( array_filter( $s['diagnosis']['checks'], static function ( $c ) { return 'warn' === $c['status']; } ) );
		$theme_name = $s['theme']->get( 'Name' );
		$can_click  = $s['can_connect'] && $s['has_api'];

		if ( ! $s['has_api'] ) {
			$badge = array( 'warn', __( 'Needs WordPress 6.9', 'wpzoom-ai-connect' ) );
		} elseif ( $connected ) {
			$badge = array( 'ok', sprintf( /* translators: %s: user display name */ __( 'Connected as %s', 'wpzoom-ai-connect' ), $s['connections'][0]['user'] ) );
		} elseif ( ! $s['can_connect'] ) {
			$badge = array( 'warn', __( 'Needs HTTPS', 'wpzoom-ai-connect' ) );
		} else {
			$badge = array( 'off', __( 'Not connected yet', 'wpzoom-ai-connect' ) );
		}

		$starter_url = $s['starter'] ? menu_page_url( 'inspiro-demo', false ) : '';
		$theme_dash  = menu_page_url( 'wpzoom_license', false );
		$kinds       = array_keys( array_filter( $s['content'] ) );
		$kind_label  = array( 'forms' => __( 'forms', 'wpzoom-ai-connect' ), 'portfolio' => __( 'portfolio items', 'wpzoom-ai-connect' ), 'recipes' => __( 'recipe cards', 'wpzoom-ai-connect' ) );
		?>
		<div class="wrap wzai" id="wzai">
			<h1 class="screen-reader-text"><?php esc_html_e( 'AI Connect', 'wpzoom-ai-connect' ); ?></h1>
			<div class="wzai-shell">

				<aside class="wzai-side">
					<div class="wzai-side__brand">
						<span class="wzai-side__mark"><?php echo self::icon( 'spark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="wzai-side__title"><?php esc_html_e( 'AI Connect', 'wpzoom-ai-connect' ); ?><span class="wzai-side__version"><?php echo esc_html( WPZOOM_AI_CONNECT_VERSION ); ?></span></span>
					</div>
					<div class="wzai-side__label"><?php esc_html_e( 'AI CONNECT', 'wpzoom-ai-connect' ); ?></div>
					<ul class="wzai-nav">
						<li><a class="is-active" href="#wzai-start"><?php echo self::icon( 'home' ); // phpcs:ignore ?><?php esc_html_e( 'Get started', 'wpzoom-ai-connect' ); ?></a></li>
						<li><a href="#wzai-can"><?php echo self::icon( 'grid' ); // phpcs:ignore ?><?php esc_html_e( 'What your AI can do', 'wpzoom-ai-connect' ); ?></a></li>
						<?php if ( $warnings ) : ?>
							<li><a href="#wzai-checkups"><?php echo self::icon( 'shield' ); // phpcs:ignore ?><?php esc_html_e( 'Checkups', 'wpzoom-ai-connect' ); ?></a></li>
						<?php endif; ?>
						<li><a href="#wzai-dev"><?php echo self::icon( 'code' ); // phpcs:ignore ?><?php esc_html_e( 'For developers', 'wpzoom-ai-connect' ); ?></a></li>
					</ul>
					<div class="wzai-side__label"><?php esc_html_e( 'LINKS', 'wpzoom-ai-connect' ); ?></div>
					<ul class="wzai-nav">
						<li><a href="<?php echo esc_url( self::CONNECTOR_ORIGIN . '/sites' ); ?>" target="_blank" rel="noopener"><?php echo self::icon( 'user' ); // phpcs:ignore ?><?php esc_html_e( 'Your WPZOOM AI account', 'wpzoom-ai-connect' ); ?></a></li>
						<li><a href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>"><?php echo self::icon( 'brush' ); // phpcs:ignore ?><?php esc_html_e( 'Customizer', 'wpzoom-ai-connect' ); ?></a></li>
						<?php if ( $theme_dash ) : ?>
							<li><a href="<?php echo esc_url( $theme_dash ); ?>"><?php echo self::icon( 'layout' ); // phpcs:ignore ?><?php echo esc_html( sprintf( /* translators: %s: theme name */ __( '%s Dashboard', 'wpzoom-ai-connect' ), $theme_name ) ); ?></a></li>
						<?php endif; ?>
					</ul>
				</aside>

				<div class="wzai-main">

					<?php
					if ( $just_done || ( $connected && isset( $_GET['welcome'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						self::notice( 'ok', '<strong>' . esc_html__( 'Connected.', 'wpzoom-ai-connect' ) . '</strong> ' . esc_html__( 'Go back to your AI and say "show me my site overview" to start.', 'wpzoom-ai-connect' ) );
					} elseif ( $just_gone ) {
						self::notice( 'info', esc_html__( 'Disconnected. Your AI can no longer reach this site until you connect again.', 'wpzoom-ai-connect' ) );
					}
					if ( ! $s['has_api'] ) {
						self::notice( 'warn', esc_html__( 'This plugin needs WordPress 6.9 or newer. Update WordPress from Dashboard → Updates, then come back.', 'wpzoom-ai-connect' ) );
					} elseif ( ! $s['can_connect'] && ! $connected ) {
						self::notice( 'warn', $s['https']
							? esc_html__( 'Application passwords are turned off on this site, so AI assistants cannot sign in. A security plugin usually does this; allow them and reload this page.', 'wpzoom-ai-connect' )
							: esc_html__( 'Your site is not served over HTTPS yet, so AI assistants cannot connect safely. Ask your host to enable SSL (most do it free), then come back.', 'wpzoom-ai-connect' ) );
					}
					?>

					<div class="wzai-hero">
						<div class="wzai-hero__top">
							<h1><?php
								echo esc_html( $s['theme_ok']
									? sprintf( /* translators: %s: theme name */ __( 'Your AI just learned %s', 'wpzoom-ai-connect' ), $theme_name )
									: __( 'Let your AI work on this site', 'wpzoom-ai-connect' ) );
							?></h1>
							<span class="wzai-badge wzai-badge--<?php echo esc_attr( $badge[0] ); ?>"><span class="wzai-dot"></span> <?php echo esc_html( $badge[1] ); ?></span>
						</div>
						<p><?php esc_html_e( 'Talk to your site the way you would to a designer: change colors and layouts, add pages and sections, import a starter site, create forms. Claude, ChatGPT and other AI assistants work with it.', 'wpzoom-ai-connect' ); ?></p>
						<div class="wzai-hero__actions">
							<?php if ( $connected ) : ?>
								<a class="wzai-btn wzai-btn--primary" href="https://claude.ai/new" target="_blank" rel="noopener" data-open-ai><?php esc_html_e( 'Open Claude', 'wpzoom-ai-connect' ); ?></a>
								<a class="wzai-btn wzai-btn--secondary" href="#wzai-can"><?php esc_html_e( 'What can it do?', 'wpzoom-ai-connect' ); ?> &rarr;</a>
							<?php elseif ( $can_click ) : ?>
								<a class="wzai-btn wzai-btn--primary" href="<?php echo esc_url( $s['connect_url'] ); ?>"><?php esc_html_e( 'Connect this site', 'wpzoom-ai-connect' ); ?></a>
								<a class="wzai-btn wzai-btn--secondary" href="#wzai-guide"><?php esc_html_e( 'How it works', 'wpzoom-ai-connect' ); ?> &rarr;</a>
							<?php else : ?>
								<a class="wzai-btn wzai-btn--secondary" href="#wzai-checkups"><?php esc_html_e( 'See what to fix', 'wpzoom-ai-connect' ); ?> &rarr;</a>
							<?php endif; ?>
						</div>
					</div>

					<?php
					if ( $s['other'] ) {
						self::notice( 'info', sprintf( /* translators: %s: plugin names */ esc_html__( 'You already use %s. Your WPZOOM tools show up there too, nothing else to set up.', 'wpzoom-ai-connect' ), '<strong>' . esc_html( implode( ', ', $s['other'] ) ) . '</strong>' ) );
					}
					?>

					<!-- Get started -->
					<section class="wzai-section" id="wzai-start">
						<div class="wzai-section__head">
							<h2><?php esc_html_e( 'Get started in three steps', 'wpzoom-ai-connect' ); ?></h2>
							<p><?php esc_html_e( 'About a minute. Nothing to install on your computer.', 'wpzoom-ai-connect' ); ?></p>
						</div>
						<div class="wzai-grid wzai-grid--3">

							<div class="wzai-card wzai-card--done">
								<h3 class="wzai-card__title"><span class="wzai-step__num"><?php echo self::icon( 'check' ); // phpcs:ignore ?></span><?php esc_html_e( 'Pick your AI', 'wpzoom-ai-connect' ); ?></h3>
								<div class="wzai-card__about" role="group" aria-label="<?php esc_attr_e( 'AI assistant', 'wpzoom-ai-connect' ); ?>">
									<button type="button" class="wzai-choice" data-client="claude" aria-pressed="true"><span class="wzai-choice__icon"><?php echo self::icon( 'claude' ); // phpcs:ignore ?></span><span><span class="wzai-choice__label">Claude</span><span class="wzai-choice__hint"><?php esc_html_e( 'claude.ai, desktop app, Claude Code', 'wpzoom-ai-connect' ); ?></span></span></button>
									<button type="button" class="wzai-choice" data-client="chatgpt" aria-pressed="false"><span class="wzai-choice__icon"><?php echo self::icon( 'chatgpt' ); // phpcs:ignore ?></span><span><span class="wzai-choice__label">ChatGPT</span><span class="wzai-choice__hint"><?php esc_html_e( 'chatgpt.com connectors', 'wpzoom-ai-connect' ); ?></span></span></button>
									<button type="button" class="wzai-choice" data-client="other" aria-pressed="false"><span class="wzai-choice__icon"><?php echo self::icon( 'terminal' ); // phpcs:ignore ?></span><span><span class="wzai-choice__label"><?php esc_html_e( 'Cursor and others', 'wpzoom-ai-connect' ); ?></span><span class="wzai-choice__hint"><?php esc_html_e( 'any app that speaks MCP', 'wpzoom-ai-connect' ); ?></span></span></button>
								</div>
								<div class="wzai-card__foot"><?php esc_html_e( 'The same connection works in all of them.', 'wpzoom-ai-connect' ); ?></div>
							</div>

							<div class="wzai-card <?php echo $connected ? 'wzai-card--done' : ( $can_click ? 'wzai-card--active' : '' ); ?>">
								<h3 class="wzai-card__title"><span class="wzai-step__num"><?php echo $connected ? self::icon( 'check' ) : '2'; // phpcs:ignore ?></span><?php esc_html_e( 'Connect this site', 'wpzoom-ai-connect' ); ?></h3>
								<?php if ( $connected ) : ?>
									<div class="wzai-card__about">
										<?php foreach ( array_slice( $s['connections'], 0, 3 ) as $c ) : ?>
											<div class="wzai-conn">
												<div><strong><?php echo esc_html( $c['user'] ); ?></strong><span><?php
													echo esc_html( $c['last_used']
														? sprintf( /* translators: %s: human time diff */ __( 'Last used %s ago', 'wpzoom-ai-connect' ), human_time_diff( $c['last_used'] ) )
														: sprintf( /* translators: %s: human time diff */ __( 'Connected %s ago, not used yet', 'wpzoom-ai-connect' ), human_time_diff( $c['created'] ) ) );
												?></span></div>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect this AI from the site?', 'wpzoom-ai-connect' ) ); ?>');">
													<?php wp_nonce_field( 'wpzoom_ai_disconnect' ); ?>
													<input type="hidden" name="action" value="wpzoom_ai_disconnect">
													<input type="hidden" name="user_id" value="<?php echo (int) $c['user_id']; ?>">
													<input type="hidden" name="uuid" value="<?php echo esc_attr( $c['uuid'] ); ?>">
													<button type="submit" class="wzai-btn wzai-btn--ghost wzai-btn--sm"><?php esc_html_e( 'Disconnect', 'wpzoom-ai-connect' ); ?></button>
												</form>
											</div>
										<?php endforeach; ?>
									</div>
									<div class="wzai-card__actions"><a class="wzai-btn wzai-btn--secondary wzai-btn--block" href="<?php echo esc_url( $s['connect_url'] ); ?>"><?php esc_html_e( 'Connect another account', 'wpzoom-ai-connect' ); ?></a></div>
									<div class="wzai-card__foot"><?php esc_html_e( 'Your AI acts with the permissions of the connected user.', 'wpzoom-ai-connect' ); ?></div>
								<?php else : ?>
									<p class="wzai-card__about"><?php esc_html_e( 'Sign in with your email, approve the connection on this site, and you are back here.', 'wpzoom-ai-connect' ); ?></p>
									<div class="wzai-card__actions">
										<?php if ( $can_click ) : ?>
											<a class="wzai-btn wzai-btn--primary wzai-btn--lg wzai-btn--block" href="<?php echo esc_url( $s['connect_url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: site host */ __( 'Connect %s', 'wpzoom-ai-connect' ), $s['site_label'] ) ); ?></a>
										<?php else : ?>
											<span class="wzai-btn wzai-btn--primary wzai-btn--lg wzai-btn--block" aria-disabled="true"><?php esc_html_e( 'Connect this site', 'wpzoom-ai-connect' ); ?></span>
										<?php endif; ?>
									</div>
									<div class="wzai-card__foot"><?php esc_html_e( 'You can disconnect any time from this page.', 'wpzoom-ai-connect' ); ?></div>
								<?php endif; ?>
							</div>

							<div class="wzai-card <?php echo $connected ? 'wzai-card--active' : ''; ?>">
								<h3 class="wzai-card__title"><span class="wzai-step__num">3</span><?php esc_html_e( 'Say this to your AI', 'wpzoom-ai-connect' ); ?></h3>
								<div class="wzai-card__about">
									<?php foreach ( $prompts as $prompt ) : ?>
										<div class="wzai-prompt"><span><?php echo esc_html( $prompt ); ?></span><button type="button" data-copy="<?php echo esc_attr( $prompt ); ?>" aria-label="<?php esc_attr_e( 'Copy', 'wpzoom-ai-connect' ); ?>"><?php echo self::icon( 'copy' ); // phpcs:ignore ?></button></div>
									<?php endforeach; ?>
								</div>
								<div class="wzai-card__foot"><?php esc_html_e( 'Plain language works. Your AI asks before it changes anything.', 'wpzoom-ai-connect' ); ?></div>
							</div>
						</div>

						<div class="wzai-card wzai-card--soft wzai-guide wzai-mt-24" id="wzai-guide">
							<div data-guide="claude">
								<h3 class="wzai-card__title"><?php echo self::icon( 'claude' ); // phpcs:ignore ?><?php esc_html_e( 'Add WPZOOM to Claude', 'wpzoom-ai-connect' ); ?></h3>
								<ol>
									<li><?php printf( /* translators: %s: link */ esc_html__( 'Open %s and choose "Add custom connector".', 'wpzoom-ai-connect' ), '<a href="https://claude.ai/new#customize/connectors/yours" target="_blank" rel="noopener">claude.ai → Customize → Connectors</a>' ); ?></li>
									<li><?php esc_html_e( 'Name it WPZOOM and paste this address:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); // phpcs:ignore ?></li>
									<li><?php esc_html_e( 'Press Connect. Claude asks you to sign in with your email (we send a code).', 'wpzoom-ai-connect' ); ?></li>
									<li><?php esc_html_e( 'Come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
								</ol>
							</div>
							<div data-guide="chatgpt" hidden>
								<h3 class="wzai-card__title"><?php echo self::icon( 'chatgpt' ); // phpcs:ignore ?><?php esc_html_e( 'Add WPZOOM to ChatGPT', 'wpzoom-ai-connect' ); ?></h3>
								<ol>
									<li><?php printf( /* translators: %s: link */ esc_html__( 'Open %s. If there is no "Create" button, turn on Developer mode under Advanced.', 'wpzoom-ai-connect' ), '<a href="https://chatgpt.com/#settings/Connectors" target="_blank" rel="noopener">ChatGPT → Settings → Connectors</a>' ); ?></li>
									<li><?php esc_html_e( 'Create a connector named WPZOOM with this address and OAuth authentication:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); // phpcs:ignore ?></li>
									<li><?php esc_html_e( 'Sign in with your email when ChatGPT asks (we send a code).', 'wpzoom-ai-connect' ); ?></li>
									<li><?php esc_html_e( 'Come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
								</ol>
							</div>
							<div data-guide="other" hidden>
								<h3 class="wzai-card__title"><?php echo self::icon( 'terminal' ); // phpcs:ignore ?><?php esc_html_e( 'Add WPZOOM to Cursor, Claude Code or any MCP app', 'wpzoom-ai-connect' ); ?></h3>
								<ol>
									<li><?php esc_html_e( 'Claude Code, in a terminal:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( 'claude mcp add --transport http wpzoom ' . self::CONNECTOR_URL ); // phpcs:ignore ?></li>
									<li><?php esc_html_e( 'Cursor and others: add a server named WPZOOM with this address (Streamable HTTP, OAuth):', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); // phpcs:ignore ?></li>
									<li><?php esc_html_e( 'Sign in with your email when the app opens the browser, then come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
								</ol>
							</div>
						</div>
					</section>

					<!-- What your AI can do -->
					<section class="wzai-section" id="wzai-can">
						<div class="wzai-section__head"><h2><?php esc_html_e( 'What your AI can do on this site', 'wpzoom-ai-connect' ); ?></h2></div>
						<div class="wzai-grid wzai-grid--3">
							<?php
							if ( $s['theme_ok'] ) {
								self::card( 'palette', __( 'Theme and design', 'wpzoom-ai-connect' ),
									sprintf( /* translators: %d: count */ _n( '%d theme setting it can read and change: colors, palettes, fonts, header and footer layouts.', '%d theme settings it can read and change: colors, palettes, fonts, header and footer layouts.', $s['settings_total'], 'wpzoom-ai-connect' ), $s['settings_total'] ),
									array( array( __( 'Open Customizer', 'wpzoom-ai-connect' ), admin_url( 'customize.php' ) ) ) );
							} else {
								self::card( 'palette', __( 'Theme and design', 'wpzoom-ai-connect' ),
									__( 'Theme settings work with WPZOOM themes. With another theme, your AI can still build pages, forms and checkups.', 'wpzoom-ai-connect' ),
									array( array( __( 'Browse WPZOOM themes', 'wpzoom-ai-connect' ), 'https://www.wpzoom.com/themes/', false, true ) ), 'wzai-card--soft' );
							}
							self::card( 'layout', __( 'Pages and sections', 'wpzoom-ai-connect' ),
								$s['patterns']
									? sprintf( /* translators: %d: count */ _n( '%d ready-made section it can drop into any page: hero, services, pricing, team, FAQ, contact.', '%d ready-made sections it can drop into any page: hero, services, pricing, team, FAQ, contact.', $s['patterns'], 'wpzoom-ai-connect' ), $s['patterns'] )
									: __( 'It can create and edit pages. Ready-made design sections come with WPZOOM themes.', 'wpzoom-ai-connect' ),
								array( array( __( 'View pages', 'wpzoom-ai-connect' ), admin_url( 'edit.php?post_type=page' ) ) ) );
							if ( $s['starter'] ) {
								self::card( 'wand', __( 'Starter sites', 'wpzoom-ai-connect' ),
									$s['imported']
										? sprintf( /* translators: %s: demo id */ __( 'You imported "%s". Ask your AI to adapt its pages to your business.', 'wpzoom-ai-connect' ), $s['imported'] )
										: sprintf( /* translators: %d: count */ _n( '%d complete demo it can import and then adapt to your business, in one conversation.', '%d complete demos it can import and then adapt to your business, in one conversation.', $s['demos'], 'wpzoom-ai-connect' ), $s['demos'] ),
									$starter_url ? array( array( __( 'Browse starter sites', 'wpzoom-ai-connect' ), $starter_url ) ) : array() );
							} else {
								self::card( 'wand', __( 'Starter sites', 'wpzoom-ai-connect' ),
									__( 'Install the free Inspiro Starter Sites plugin and your AI can import a complete demo for you.', 'wpzoom-ai-connect' ),
									array( array( __( 'Install plugin', 'wpzoom-ai-connect' ), admin_url( 'plugin-install.php?s=inspiro%20starter%20sites&tab=search&type=term' ) ) ), 'wzai-card--soft' );
							}
							self::card( 'form', __( 'Forms, portfolio, recipes', 'wpzoom-ai-connect' ),
								$kinds
									? sprintf( /* translators: %s: list of content types */ __( 'Ready on this site: %s. Describe what you need and it builds it.', 'wpzoom-ai-connect' ), implode( ', ', array_map( static function ( $k ) use ( $kind_label ) { return $kind_label[ $k ]; }, $kinds ) ) )
									: __( 'Add WPZOOM Forms, Portfolio or Recipe Card and your AI can create them by description.', 'wpzoom-ai-connect' ),
								array(), $kinds ? '' : 'wzai-card--soft' );
							self::card( 'shield', __( 'Checkups', 'wpzoom-ai-connect' ),
								$s['diagnosis']['summary']['verdict'] ? $s['diagnosis']['summary']['verdict'] . ' ' . __( 'License, HTTPS, permalinks, front page, slideshow and menus are checked.', 'wpzoom-ai-connect' ) : __( 'Ask your AI for a checkup of license, HTTPS, permalinks, front page and menus.', 'wpzoom-ai-connect' ),
								$warnings ? array( array( __( 'See what to fix', 'wpzoom-ai-connect' ), '#wzai-checkups' ) ) : array(),
								'wzai-card--soft',
								$warnings ? ' <span class="wzai-badge wzai-badge--warn">' . esc_html( sprintf( /* translators: %d: count */ _n( '%d to fix', '%d to fix', count( $warnings ), 'wpzoom-ai-connect' ), count( $warnings ) ) ) . '</span>' : ' <span class="wzai-badge wzai-badge--ok">' . esc_html__( 'All good', 'wpzoom-ai-connect' ) . '</span>' );
							self::card( 'lock', __( 'Safe by design', 'wpzoom-ai-connect' ),
								__( 'Your AI works as the WordPress user who connected, asks before changing anything, and loses access the moment you disconnect.', 'wpzoom-ai-connect' ),
								array( array( __( 'Your WPZOOM AI account', 'wpzoom-ai-connect' ), self::CONNECTOR_ORIGIN . '/sites', false, true ) ), 'wzai-card--soft' );
							?>
						</div>
					</section>

					<?php if ( $warnings ) : ?>
						<section class="wzai-section" id="wzai-checkups">
							<div class="wzai-section__head">
								<h2><?php esc_html_e( 'Worth fixing', 'wpzoom-ai-connect' ); ?></h2>
								<p><?php esc_html_e( 'Your AI can do most of these: say "run a checkup and fix what you can".', 'wpzoom-ai-connect' ); ?></p>
							</div>
							<?php foreach ( array_slice( $warnings, 0, 6 ) as $check ) : ?>
								<div class="wzai-check wzai-check--warn">
									<span class="wzai-check__icon"><?php echo self::icon( 'warn' ); // phpcs:ignore ?></span>
									<div>
										<div class="wzai-check__title"><?php echo esc_html( $check['title'] ); ?></div>
										<?php if ( ! empty( $check['detail'] ) ) : ?><div class="wzai-check__detail"><?php echo esc_html( $check['detail'] ); ?></div><?php endif; ?>
										<?php if ( ! empty( $check['fix'] ) ) : ?><div class="wzai-check__fix"><?php echo esc_html( $check['fix'] ); ?></div><?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</section>
					<?php endif; ?>

					<section class="wzai-section" id="wzai-dev">
						<details class="wzai-details">
							<summary><?php echo self::icon( 'chevron' ); // phpcs:ignore ?><?php esc_html_e( 'For developers', 'wpzoom-ai-connect' ); ?> <small><?php esc_html_e( 'endpoints, abilities and other MCP plugins', 'wpzoom-ai-connect' ); ?></small></summary>
							<table class="wzai-table">
								<tbody>
								<tr><th><?php esc_html_e( 'Connector', 'wpzoom-ai-connect' ); ?></th><td><code><?php echo esc_html( self::CONNECTOR_URL ); ?></code> <span class="wzai-muted"><?php esc_html_e( 'Streamable HTTP, OAuth 2.1, hosted by WPZOOM', 'wpzoom-ai-connect' ); ?></span></td></tr>
								<tr><th><?php esc_html_e( 'Site REST', 'wpzoom-ai-connect' ); ?></th><td><code><?php echo esc_html( rest_url( 'wp-abilities/v1/abilities' ) ); ?></code> <span class="wzai-muted"><?php esc_html_e( 'Abilities API, application-password auth', 'wpzoom-ai-connect' ); ?></span></td></tr>
								<tr><th><?php esc_html_e( 'Theme', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $theme_name . ' ' . $s['theme']->get( 'Version' ) ); ?> <span class="wzai-muted"><?php echo esc_html( $s['theme_ok'] ? __( 'Customizer catalog available', 'wpzoom-ai-connect' ) : __( 'no WPZOOM Customizer catalog; theme-setting abilities are off', 'wpzoom-ai-connect' ) ); ?></span></td></tr>
								<tr><th><?php esc_html_e( 'App passwords', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $s['app_passwords'] ? __( 'Available', 'wpzoom-ai-connect' ) : __( 'Unavailable', 'wpzoom-ai-connect' ) ); ?> · <a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'manage on your profile', 'wpzoom-ai-connect' ); ?></a></td></tr>
								<tr><th><?php esc_html_e( 'Other MCP plugins', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $s['other'] ? implode( ', ', $s['other'] ) : __( 'None detected', 'wpzoom-ai-connect' ) ); ?></td></tr>
								</tbody>
							</table>
							<table class="wzai-table wzai-mt-24">
								<thead><tr><th><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Abilities (%d)', 'wpzoom-ai-connect' ), count( $s['abilities'] ) ) ); ?></th><th><?php esc_html_e( 'What it does', 'wpzoom-ai-connect' ); ?></th><th><?php esc_html_e( 'Writes', 'wpzoom-ai-connect' ); ?></th></tr></thead>
								<tbody>
								<?php foreach ( $s['abilities'] as $ability ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $ability['label'] ); ?></strong><br><code><?php echo esc_html( $ability['name'] ); ?></code></td>
										<td><?php echo esc_html( $ability['description'] ); ?></td>
										<td><?php echo $ability['readonly'] ? esc_html__( 'No', 'wpzoom-ai-connect' ) : esc_html__( 'Yes', 'wpzoom-ai-connect' ); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</details>
					</section>

				</div>
			</div>
		</div>
		<?php
	}
}
