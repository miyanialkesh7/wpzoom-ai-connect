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
			'external' => '<path d="M7 17L17 7M8 7h9v9"/>',
			'claude'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8M12 8v8"/>',
			'chatgpt'  => '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M8 12h8"/>',
			'terminal' => '<path d="M4 17l6-5-6-5M12 19h8"/>',
			'palette'  => '<circle cx="12" cy="12" r="9"/><circle cx="8.5" cy="10" r="1.2"/><circle cx="12" cy="7.5" r="1.2"/><circle cx="15.5" cy="10" r="1.2"/>',
			'layout'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/>',
			'wand'     => '<path d="M5 19l4-4M14 4l6 6-9 9H5v-6z"/>',
			'form'     => '<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M8 10h8M8 14h5"/>',
			'shield'   => '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/>',
			'chevron'  => '<path d="M9 6l6 6-6 6"/>',
		);
		$width = in_array( $name, array( 'check', 'warn', 'info' ), true ) ? 3 : 2;
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	private static function copy_field( string $value ): string {
		return '<span class="wzai-copy"><span class="wzai-copy__text">' . esc_html( $value ) . '</span><button type="button" class="wzai-btn wzai-btn--ghost wzai-btn--sm wzai-copy__btn" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'wpzoom-ai-connect' ) . '</button></span>';
	}

	/* ---------- the screen ---------- */

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s           = self::state();
		$connected   = ! empty( $s['connections'] );
		$just_done   = isset( $_GET['wzai_connected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$just_gone   = isset( $_GET['wzai_disconnected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prompts     = self::prompts( $s );
		$warnings    = array_values( array_filter( $s['diagnosis']['checks'], static function ( $c ) { return 'warn' === $c['status']; } ) );
		$theme_name  = $s['theme']->get( 'Name' );

		if ( ! $s['has_api'] ) {
			$pill = array( 'warn', __( 'Needs WordPress 6.9', 'wpzoom-ai-connect' ) );
		} elseif ( $connected ) {
			$pill = array( 'ok', sprintf( /* translators: %s: user display name */ __( 'Connected as %s', 'wpzoom-ai-connect' ), $s['connections'][0]['user'] ) );
		} elseif ( ! $s['can_connect'] ) {
			$pill = array( 'warn', __( 'Needs HTTPS', 'wpzoom-ai-connect' ) );
		} else {
			$pill = array( 'ok', __( 'Ready to connect', 'wpzoom-ai-connect' ) );
		}
		?>
		<div class="wrap wzai" id="wzai">

			<?php if ( $just_done || ( $connected && isset( $_GET['welcome'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wzai-notice wzai-notice--ok" role="status"><?php echo self::icon( 'check' ); ?><div><strong><?php esc_html_e( 'Connected.', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'Go back to your AI and say "show me my site overview" to start.', 'wpzoom-ai-connect' ); ?></div></div>
			<?php elseif ( $just_gone ) : ?>
				<div class="wzai-notice wzai-notice--info" role="status"><?php echo self::icon( 'info' ); ?><div><?php esc_html_e( 'Disconnected. Your AI can no longer reach this site until you connect again.', 'wpzoom-ai-connect' ); ?></div></div>
			<?php endif; ?>

			<!-- Hero -->
			<div class="wzai-panel wzai-panel--hero">
				<div class="wzai-row wzai-row--between">
					<div class="wzai-brand">
						<div class="wzai-brand__mark"><?php echo self::icon( 'spark' ); ?></div>
						<div>
							<h1 class="wzai-brand__title"><?php esc_html_e( 'AI Connect', 'wpzoom-ai-connect' ); ?></h1>
							<div class="wzai-brand__sub"><?php
								echo esc_html( $s['theme_ok']
									? sprintf( /* translators: %s: theme name */ __( 'Your AI just learned %s.', 'wpzoom-ai-connect' ), $theme_name )
									: __( 'Let Claude, ChatGPT or any AI assistant work on this site.', 'wpzoom-ai-connect' ) );
							?></div>
						</div>
					</div>
					<span class="wzai-pill wzai-pill--<?php echo esc_attr( $pill[0] ); ?>"><span class="wzai-dot"></span> <?php echo esc_html( $pill[1] ); ?></span>
				</div>
				<p class="wzai-mt-16" style="max-width:720px"><?php esc_html_e( 'Talk to your site the way you would to a designer: change colors and layouts, add pages and sections, import a starter site, create forms. Three steps and you are set.', 'wpzoom-ai-connect' ); ?></p>

				<?php if ( ! $s['has_api'] ) : ?>
					<div class="wzai-notice wzai-notice--warn wzai-mt-16"><?php echo self::icon( 'warn' ); ?><div><?php esc_html_e( 'This plugin needs WordPress 6.9 or newer. Update WordPress from Dashboard → Updates, then come back.', 'wpzoom-ai-connect' ); ?></div></div>
				<?php elseif ( ! $s['can_connect'] && ! $connected ) : ?>
					<div class="wzai-notice wzai-notice--warn wzai-mt-16"><?php echo self::icon( 'warn' ); ?><div><?php
						echo $s['https']
							? esc_html__( 'Application passwords are turned off on this site, so AI assistants cannot sign in. A security plugin usually does this; allow them and reload this page.', 'wpzoom-ai-connect' )
							: esc_html__( 'Your site is not served over HTTPS yet, so AI assistants cannot connect safely. Ask your host to enable SSL (most do it free), then come back.', 'wpzoom-ai-connect' );
					?></div></div>
				<?php endif; ?>
				<?php if ( $s['other'] ) : ?>
					<div class="wzai-notice wzai-notice--info wzai-mt-16"><?php echo self::icon( 'info' ); ?><div><?php
						printf( /* translators: %s: plugin names */ esc_html__( 'You already use %s. Your WPZOOM tools show up there too, nothing else to set up.', 'wpzoom-ai-connect' ), '<strong>' . esc_html( implode( ', ', $s['other'] ) ) . '</strong>' );
					?></div></div>
				<?php endif; ?>
			</div>

			<!-- Steps -->
			<div class="wzai-grid wzai-grid--3">

				<div class="wzai-step wzai-step--done" data-step="1">
					<div class="wzai-row"><span class="wzai-step__num">1</span><span class="wzai-step__title"><?php esc_html_e( 'Pick your AI', 'wpzoom-ai-connect' ); ?></span></div>
					<div class="wzai-stack" role="group" aria-label="<?php esc_attr_e( 'AI assistant', 'wpzoom-ai-connect' ); ?>">
						<button type="button" class="wzai-choice" data-client="claude" aria-pressed="true"><span class="wzai-choice__icon"><?php echo self::icon( 'claude' ); ?></span><span><span class="wzai-choice__label">Claude</span><br><span class="wzai-choice__hint"><?php esc_html_e( 'claude.ai, desktop app, Claude Code', 'wpzoom-ai-connect' ); ?></span></span></button>
						<button type="button" class="wzai-choice" data-client="chatgpt" aria-pressed="false"><span class="wzai-choice__icon"><?php echo self::icon( 'chatgpt' ); ?></span><span><span class="wzai-choice__label">ChatGPT</span><br><span class="wzai-choice__hint"><?php esc_html_e( 'chatgpt.com connectors', 'wpzoom-ai-connect' ); ?></span></span></button>
						<button type="button" class="wzai-choice" data-client="other" aria-pressed="false"><span class="wzai-choice__icon"><?php echo self::icon( 'terminal' ); ?></span><span><span class="wzai-choice__label"><?php esc_html_e( 'Cursor and others', 'wpzoom-ai-connect' ); ?></span><br><span class="wzai-choice__hint"><?php esc_html_e( 'any app that speaks MCP', 'wpzoom-ai-connect' ); ?></span></span></button>
					</div>
					<div class="wzai-step__foot"><?php esc_html_e( 'The same connection works in all of them; pick the one you use most.', 'wpzoom-ai-connect' ); ?></div>
				</div>

				<div class="wzai-step <?php echo $connected ? 'wzai-step--done' : ( $s['can_connect'] ? 'wzai-step--active' : '' ); ?>" data-step="2">
					<div class="wzai-row"><span class="wzai-step__num">2</span><span class="wzai-step__title"><?php esc_html_e( 'Connect this site', 'wpzoom-ai-connect' ); ?></span></div>
					<?php if ( $connected ) : ?>
						<div class="wzai-step__body">
							<?php foreach ( array_slice( $s['connections'], 0, 3 ) as $c ) : ?>
								<div class="wzai-row wzai-row--between" style="padding:6px 0">
									<span><strong><?php echo esc_html( $c['user'] ); ?></strong><br><span class="wzai-small wzai-muted"><?php
										echo esc_html( $c['last_used']
											? sprintf( /* translators: %s: human time diff */ __( 'Last used %s ago', 'wpzoom-ai-connect' ), human_time_diff( $c['last_used'] ) )
											: sprintf( /* translators: %s: human time diff */ __( 'Connected %s ago, not used yet', 'wpzoom-ai-connect' ), human_time_diff( $c['created'] ) ) );
									?></span></span>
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
						<a class="wzai-btn wzai-btn--secondary wzai-btn--block" href="<?php echo esc_url( $s['connect_url'] ); ?>"><?php esc_html_e( 'Connect another account', 'wpzoom-ai-connect' ); ?></a>
						<div class="wzai-step__foot"><?php esc_html_e( 'Your AI acts with the permissions of the connected user.', 'wpzoom-ai-connect' ); ?></div>
					<?php else : ?>
						<div class="wzai-step__body"><?php esc_html_e( 'Sign in with your email, approve the connection on this site, and you are back here. About a minute.', 'wpzoom-ai-connect' ); ?></div>
						<?php if ( $s['can_connect'] && $s['has_api'] ) : ?>
							<a class="wzai-btn wzai-btn--primary wzai-btn--lg wzai-btn--block" href="<?php echo esc_url( $s['connect_url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: site host */ __( 'Connect %s', 'wpzoom-ai-connect' ), $s['site_label'] ) ); ?></a>
						<?php else : ?>
							<span class="wzai-btn wzai-btn--primary wzai-btn--lg wzai-btn--block" aria-disabled="true" disabled><?php esc_html_e( 'Connect this site', 'wpzoom-ai-connect' ); ?></span>
						<?php endif; ?>
						<div class="wzai-step__foot"><?php esc_html_e( 'You can disconnect any time from this page.', 'wpzoom-ai-connect' ); ?></div>
					<?php endif; ?>
				</div>

				<div class="wzai-step <?php echo $connected ? 'wzai-step--active' : ''; ?>" data-step="3">
					<div class="wzai-row"><span class="wzai-step__num">3</span><span class="wzai-step__title"><?php esc_html_e( 'Say this to your AI', 'wpzoom-ai-connect' ); ?></span></div>
					<div class="wzai-stack">
						<?php foreach ( $prompts as $prompt ) : ?>
							<div class="wzai-prompt"><span><?php echo esc_html( $prompt ); ?></span><button type="button" data-copy="<?php echo esc_attr( $prompt ); ?>" aria-label="<?php esc_attr_e( 'Copy', 'wpzoom-ai-connect' ); ?>"><?php echo self::icon( 'copy' ); ?></button></div>
						<?php endforeach; ?>
					</div>
					<div class="wzai-step__foot"><?php esc_html_e( 'Plain language works. Your AI asks before it changes anything.', 'wpzoom-ai-connect' ); ?></div>
				</div>
			</div>

			<!-- Per-client guide -->
			<div class="wzai-guide wzai-mt-16" id="wzai-guide">
				<div data-guide="claude">
					<strong><?php esc_html_e( 'Add WPZOOM to Claude', 'wpzoom-ai-connect' ); ?></strong>
					<ol>
						<li><?php printf( /* translators: %s: link */ esc_html__( 'Open %s and choose "Add custom connector".', 'wpzoom-ai-connect' ), '<a href="https://claude.ai/settings/connectors" target="_blank" rel="noopener">claude.ai → Settings → Connectors</a>' ); ?></li>
						<li><?php esc_html_e( 'Name it WPZOOM and paste this address:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); ?></li>
						<li><?php esc_html_e( 'Press Connect. Claude asks you to sign in with your email (we send a code).', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'Come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
					</ol>
				</div>
				<div data-guide="chatgpt" hidden>
					<strong><?php esc_html_e( 'Add WPZOOM to ChatGPT', 'wpzoom-ai-connect' ); ?></strong>
					<ol>
						<li><?php printf( /* translators: %s: link */ esc_html__( 'Open %s. If there is no "Create" button, turn on Developer mode under Advanced.', 'wpzoom-ai-connect' ), '<a href="https://chatgpt.com/#settings/Connectors" target="_blank" rel="noopener">ChatGPT → Settings → Connectors</a>' ); ?></li>
						<li><?php esc_html_e( 'Create a connector named WPZOOM with this address and OAuth authentication:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); ?></li>
						<li><?php esc_html_e( 'Sign in with your email when ChatGPT asks (we send a code).', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'Come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
					</ol>
				</div>
				<div data-guide="other" hidden>
					<strong><?php esc_html_e( 'Add WPZOOM to Cursor, Claude Code or any MCP app', 'wpzoom-ai-connect' ); ?></strong>
					<ol>
						<li><?php esc_html_e( 'Claude Code, in a terminal:', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( 'claude mcp add --transport http wpzoom ' . self::CONNECTOR_URL ); ?></li>
						<li><?php esc_html_e( 'Cursor and others: add a server named WPZOOM with this address (Streamable HTTP, OAuth):', 'wpzoom-ai-connect' ); ?> <?php echo self::copy_field( self::CONNECTOR_URL ); ?></li>
						<li><?php esc_html_e( 'Sign in with your email when the app opens the browser, then come back here and press "Connect this site".', 'wpzoom-ai-connect' ); ?></li>
					</ol>
				</div>
			</div>

			<!-- What your AI can do here -->
			<h2 class="wzai-mt-24"><?php esc_html_e( 'What your AI can do on this site', 'wpzoom-ai-connect' ); ?></h2>
			<div class="wzai-grid wzai-grid--5 wzai-mt-8">
				<div class="wzai-tile <?php echo $s['theme_ok'] ? '' : 'wzai-tile--off'; ?>">
					<div class="wzai-tile__icon"><?php echo self::icon( 'palette' ); ?></div>
					<div class="wzai-tile__title"><?php esc_html_e( 'Theme and design', 'wpzoom-ai-connect' ); ?></div>
					<div class="wzai-tile__meta"><?php echo esc_html( $s['theme_ok'] ? sprintf( /* translators: %d: count */ _n( '%d setting', '%d settings', $s['settings_total'], 'wpzoom-ai-connect' ), $s['settings_total'] ) : __( 'Needs a WPZOOM theme', 'wpzoom-ai-connect' ) ); ?></div>
				</div>
				<div class="wzai-tile <?php echo $s['patterns'] ? '' : 'wzai-tile--off'; ?>">
					<div class="wzai-tile__icon"><?php echo self::icon( 'layout' ); ?></div>
					<div class="wzai-tile__title"><?php esc_html_e( 'Pages and sections', 'wpzoom-ai-connect' ); ?></div>
					<div class="wzai-tile__meta"><?php echo esc_html( $s['patterns'] ? sprintf( /* translators: %d: count */ _n( '%d ready-made section', '%d ready-made sections', $s['patterns'], 'wpzoom-ai-connect' ), $s['patterns'] ) : __( 'No design sections found', 'wpzoom-ai-connect' ) ); ?></div>
				</div>
				<div class="wzai-tile <?php echo $s['starter'] ? '' : 'wzai-tile--off'; ?>">
					<div class="wzai-tile__icon"><?php echo self::icon( 'wand' ); ?></div>
					<div class="wzai-tile__title"><?php esc_html_e( 'Starter sites', 'wpzoom-ai-connect' ); ?></div>
					<div class="wzai-tile__meta"><?php
						if ( $s['starter'] ) {
							echo esc_html( $s['imported'] ? sprintf( /* translators: %s: demo id */ __( '%s imported', 'wpzoom-ai-connect' ), $s['imported'] ) : sprintf( /* translators: %d: count */ _n( '%d ready to import', '%d ready to import', $s['demos'], 'wpzoom-ai-connect' ), $s['demos'] ) );
						} else {
							echo '<a href="' . esc_url( admin_url( 'plugin-install.php?s=inspiro%20starter%20sites&tab=search&type=term' ) ) . '">' . esc_html__( 'Install Inspiro Starter Sites', 'wpzoom-ai-connect' ) . '</a>';
						}
					?></div>
				</div>
				<?php $kinds = array_keys( array_filter( $s['content'] ) ); $labels = array( 'forms' => __( 'forms', 'wpzoom-ai-connect' ), 'portfolio' => __( 'portfolio', 'wpzoom-ai-connect' ), 'recipes' => __( 'recipes', 'wpzoom-ai-connect' ) ); ?>
				<div class="wzai-tile <?php echo $kinds ? '' : 'wzai-tile--off'; ?>">
					<div class="wzai-tile__icon"><?php echo self::icon( 'form' ); ?></div>
					<div class="wzai-tile__title"><?php esc_html_e( 'Forms, portfolio, recipes', 'wpzoom-ai-connect' ); ?></div>
					<div class="wzai-tile__meta"><?php echo esc_html( $kinds ? ucfirst( implode( ', ', array_map( static function ( $k ) use ( $labels ) { return $labels[ $k ]; }, $kinds ) ) ) . ' ' . __( 'ready', 'wpzoom-ai-connect' ) : __( 'Install WPZOOM Forms, Portfolio or Recipe Card', 'wpzoom-ai-connect' ) ); ?></div>
				</div>
				<div class="wzai-tile">
					<div class="wzai-tile__icon" <?php echo $warnings ? 'style="background:var(--wzai-amber-tint);color:var(--wzai-amber)"' : ''; ?>><?php echo self::icon( 'shield' ); ?></div>
					<div class="wzai-tile__title"><?php esc_html_e( 'Checkups', 'wpzoom-ai-connect' ); ?></div>
					<div class="wzai-tile__meta"><?php echo esc_html( $s['diagnosis']['summary']['verdict'] ?: __( 'Ask for a checkup', 'wpzoom-ai-connect' ) ); ?></div>
				</div>
			</div>

			<?php if ( $warnings ) : ?>
				<div class="wzai-panel wzai-panel--tight wzai-mt-16">
					<div class="wzai-row wzai-row--between">
						<h3><?php esc_html_e( 'Worth fixing', 'wpzoom-ai-connect' ); ?></h3>
						<span class="wzai-small wzai-muted"><?php esc_html_e( 'Your AI can do most of these for you: say "run a checkup and fix what you can".', 'wpzoom-ai-connect' ); ?></span>
					</div>
					<div class="wzai-mt-8">
						<?php foreach ( array_slice( $warnings, 0, 5 ) as $check ) : ?>
							<div class="wzai-check wzai-check--warn">
								<span class="wzai-check__icon"><?php echo self::icon( 'warn' ); ?></span>
								<div>
									<div class="wzai-check__title"><?php echo esc_html( $check['title'] ); ?></div>
									<?php if ( ! empty( $check['detail'] ) ) : ?><div class="wzai-check__detail"><?php echo esc_html( $check['detail'] ); ?></div><?php endif; ?>
									<?php if ( ! empty( $check['fix'] ) ) : ?><div class="wzai-check__fix"><?php echo esc_html( $check['fix'] ); ?></div><?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<!-- For developers -->
			<details class="wzai-details">
				<summary><?php echo self::icon( 'chevron' ); ?> <?php esc_html_e( 'For developers: endpoints, abilities and other MCP plugins', 'wpzoom-ai-connect' ); ?></summary>
				<div class="wzai-panel wzai-panel--tight wzai-mt-8">
					<table class="wzai-table" style="margin-top:0">
						<tbody>
						<tr><th><?php esc_html_e( 'Connector', 'wpzoom-ai-connect' ); ?></th><td><code><?php echo esc_html( self::CONNECTOR_URL ); ?></code> <span class="wzai-muted"><?php esc_html_e( '(Streamable HTTP, OAuth 2.1, hosted by WPZOOM)', 'wpzoom-ai-connect' ); ?></span></td></tr>
						<tr><th><?php esc_html_e( 'Site REST', 'wpzoom-ai-connect' ); ?></th><td><code><?php echo esc_html( rest_url( 'wp-abilities/v1/abilities' ) ); ?></code> <span class="wzai-muted"><?php esc_html_e( '(Abilities API; application-password auth)', 'wpzoom-ai-connect' ); ?></span></td></tr>
						<tr><th><?php esc_html_e( 'Theme', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $theme_name . ' ' . $s['theme']->get( 'Version' ) ); ?> <span class="wzai-muted"><?php echo esc_html( $s['theme_ok'] ? __( 'Customizer catalog available', 'wpzoom-ai-connect' ) : __( 'no WPZOOM Customizer catalog; theme-setting abilities are off', 'wpzoom-ai-connect' ) ); ?></span></td></tr>
						<tr><th><?php esc_html_e( 'Application passwords', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $s['app_passwords'] ? __( 'Available', 'wpzoom-ai-connect' ) : __( 'Unavailable', 'wpzoom-ai-connect' ) ); ?> · <a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'manage on your profile', 'wpzoom-ai-connect' ); ?></a></td></tr>
						<tr><th><?php esc_html_e( 'Other MCP plugins', 'wpzoom-ai-connect' ); ?></th><td><?php echo esc_html( $s['other'] ? implode( ', ', $s['other'] ) : __( 'None detected', 'wpzoom-ai-connect' ) ); ?></td></tr>
						</tbody>
					</table>
					<h3 class="wzai-mt-24"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Abilities (%d)', 'wpzoom-ai-connect' ), count( $s['abilities'] ) ) ); ?></h3>
					<table class="wzai-table">
						<thead><tr><th><?php esc_html_e( 'Ability', 'wpzoom-ai-connect' ); ?></th><th><?php esc_html_e( 'What it does', 'wpzoom-ai-connect' ); ?></th><th><?php esc_html_e( 'Writes', 'wpzoom-ai-connect' ); ?></th></tr></thead>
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
				</div>
			</details>
		</div>
		<?php
	}
}
