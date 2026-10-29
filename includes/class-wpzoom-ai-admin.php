<?php
/**
 * Settings → WPZOOM AI Connect: a status page that tells the site owner what the plugin exposes
 * and how to connect an AI assistant. The plugin has no settings of its own.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Admin {

	const CONNECTOR_URL = 'https://wpzoom-mcp-connector.wpzoom.workers.dev/mcp';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPZOOM_AI_CONNECT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function add_page(): void {
		add_options_page(
			__( 'WPZOOM AI Connect', 'wpzoom-ai-connect' ),
			__( 'WPZOOM AI Connect', 'wpzoom-ai-connect' ),
			'manage_options',
			'wpzoom-ai-connect',
			array( __CLASS__, 'render' )
		);
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=wpzoom-ai-connect' ) ) . '">' . esc_html__( 'Status', 'wpzoom-ai-connect' ) . '</a>' );
		return $links;
	}

	/**
	 * The abilities this plugin registered, grouped for display.
	 *
	 * @return array<int, array{name: string, label: string, description: string, readonly: bool}>
	 */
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

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$abilities     = self::abilities();
		$has_api       = function_exists( 'wp_register_ability' );
		$app_passwords = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		$theme_ok      = class_exists( 'WPZOOM_AI_Theme_Settings' ) && WPZOOM_AI_Theme_Settings::is_available();
		$theme         = wp_get_theme();
		$other         = array();
		foreach ( array( 'vibe-ai/vibe-ai.php' => 'WPVibe', 'easy-mcp-ai/easy-mcp-ai.php' => 'Easy MCP AI', 'mcp-adapter/mcp-adapter.php' => 'MCP Adapter' ) as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$other[] = $name;
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WPZOOM AI Connect', 'wpzoom-ai-connect' ); ?></h1>
			<p><?php esc_html_e( 'Lets AI assistants (Claude, ChatGPT, Cursor and any MCP client) understand and change this site through WordPress abilities. Everything runs under the permissions of the WordPress user the assistant connects as.', 'wpzoom-ai-connect' ); ?></p>

			<h2><?php esc_html_e( 'Status', 'wpzoom-ai-connect' ); ?></h2>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
				<tr><td><?php esc_html_e( 'Abilities API (WordPress 6.9+)', 'wpzoom-ai-connect' ); ?></td><td><?php echo $has_api ? '✅' : '❌ ' . esc_html__( 'Update WordPress to 6.9 or newer.', 'wpzoom-ai-connect' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Theme', 'wpzoom-ai-connect' ); ?></td><td><?php echo esc_html( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ); ?> <?php echo $theme_ok ? '✅ ' . esc_html__( 'theme settings available', 'wpzoom-ai-connect' ) : '⚠️ ' . esc_html__( 'not a WPZOOM theme: theme-setting abilities are off, the others work', 'wpzoom-ai-connect' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Application passwords', 'wpzoom-ai-connect' ); ?></td><td><?php echo $app_passwords ? '✅' : '⚠️ ' . esc_html__( 'Disabled (usually because the site is not served over HTTPS). Hosted connectors need them.', 'wpzoom-ai-connect' ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Other MCP plugins seeing these abilities', 'wpzoom-ai-connect' ); ?></td><td><?php echo $other ? esc_html( implode( ', ', $other ) ) : esc_html__( 'None detected', 'wpzoom-ai-connect' ); ?></td></tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Connect your AI', 'wpzoom-ai-connect' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'In Claude or ChatGPT, add this connector URL:', 'wpzoom-ai-connect' ); ?> <code><?php echo esc_html( self::CONNECTOR_URL ); ?></code></li>
				<li><?php esc_html_e( 'Sign in, then ask your AI to pair this site. It opens a WordPress page where you approve the connection as the user you are logged in as.', 'wpzoom-ai-connect' ); ?></li>
				<li><?php esc_html_e( 'Say "show me my site overview" to start.', 'wpzoom-ai-connect' ); ?></li>
			</ol>
			<p class="description"><?php
				printf(
					/* translators: %s: link to the profile page */
					esc_html__( 'Connections appear as application passwords on your %s. Revoke one there to disconnect an assistant.', 'wpzoom-ai-connect' ),
					'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'profile page', 'wpzoom-ai-connect' ) . '</a>'
				);
			?></p>

			<h2><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Abilities (%d)', 'wpzoom-ai-connect' ), count( $abilities ) ) ); ?></h2>
			<table class="widefat striped" style="max-width:960px">
				<thead><tr><th><?php esc_html_e( 'Ability', 'wpzoom-ai-connect' ); ?></th><th><?php esc_html_e( 'What it does', 'wpzoom-ai-connect' ); ?></th><th><?php esc_html_e( 'Writes?', 'wpzoom-ai-connect' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $abilities as $ability ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $ability['label'] ); ?></strong><br><code><?php echo esc_html( $ability['name'] ); ?></code></td>
						<td><?php echo esc_html( $ability['description'] ); ?></td>
						<td><?php echo $ability['readonly'] ? esc_html__( 'No', 'wpzoom-ai-connect' ) : esc_html__( 'Yes', 'wpzoom-ai-connect' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
