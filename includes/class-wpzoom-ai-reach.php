<?php
/**
 * "Check my site": why the site can't be connected, in plain words, with what to do about it. On the AI Connect
 * screen next to the Connect button, and in the deactivation survey when someone says they couldn't connect.
 *
 * What this site can tell by itself is said at once. The rest needs a look from outside: when the button is
 * pressed, the site's address goes to the WPZOOM connector (mcp.wpzoom.com), which asks for the site's public REST
 * API index and answers with one word (see the readme's External services). Nothing is sent before that.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Reach {

	const ACTION      = 'wpzoom_ai_check_site';
	const CONTACT_URL = 'https://www.wpzoom.com/contact/';

	public static function init(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** The button's script and styles, for the two screens that show it. */
	public static function enqueue(): void {
		wp_enqueue_style( 'wpzoom-ai-reach', plugins_url( 'assets/admin/reach.css', WPZOOM_AI_CONNECT_FILE ), array(), WPZOOM_AI_CONNECT_VERSION );
		wp_enqueue_script( 'wpzoom-ai-reach', plugins_url( 'assets/admin/reach.js', WPZOOM_AI_CONNECT_FILE ), array(), WPZOOM_AI_CONNECT_VERSION, true );
		wp_localize_script( 'wpzoom-ai-reach', 'wzaiReach', array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::ACTION ),
			'checking' => __( 'Checking, up to 20 seconds…', 'wpzoom-ai-connect' ),
			'again'    => __( 'Check again', 'wpzoom-ai-connect' ),
			'failed'   => __( 'The check did not finish. Please try again in a minute.', 'wpzoom-ai-connect' ),
		) );
	}

	/** Who may press the button: whoever sees the AI Connect screen, or can deactivate the plugin. */
	private static function allowed(): bool {
		return WPZOOM_AI_Access::can_see() || current_user_can( 'activate_plugins' );
	}

	/** What this site knows without asking anyone, or '' when the answer has to come from outside. */
	public static function local_result(): string {
		$home = home_url( '/' );
		if ( WPZOOM_AI_Admin::is_local( $home ) ) {
			return 'local';
		}
		if ( 0 !== strpos( $home, 'https://' ) ) {
			return 'no_https';
		}
		if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			return 'app_passwords';
		}
		return '';
	}

	/** The security plugin that most likely switches application passwords off: wordfence, solid or ''. */
	private static function password_blocker(): string {
		if ( class_exists( 'wfConfig' ) ) {
			return 'wordfence';
		}
		return class_exists( 'ITSEC_Core' ) ? 'solid' : '';
	}

	/** Asks the connector how the site looks from outside. */
	private static function outside(): array {
		$response = wp_remote_get( add_query_arg( 'site_url', rawurlencode( untrailingslashit( home_url() ) ), WPZOOM_AI_Admin::CONNECTOR_ORIGIN . '/check' ), array(
			'timeout'    => 20,
			'user-agent' => 'WPZOOM-AI-Connect/' . WPZOOM_AI_CONNECT_VERSION,
		) );
		$body     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['result'] ) || ! is_string( $body['result'] ) ) {
			return array( 'result' => 'check_failed' );
		}
		return array(
			'result' => sanitize_key( $body['result'] ),
			'status' => absint( $body['status'] ?? 0 ),
			'by'     => sanitize_key( is_string( $body['by'] ?? null ) ? $body['by'] : '' ),
		);
	}

	/**
	 * The explanation of a result: tone (ok, warn or info), title, text, steps and buttons.
	 *
	 * @param array $found Result from outside(), or [ 'result' => local_result() ].
	 * @return array{tone:string, title:string, text:string, steps:string[], buttons:array<int, array{0:string, 1:string, 2:bool}>}
	 */
	public static function explain( array $found ): array {
		$host    = preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) );
		$status  = (int) ( $found['status'] ?? 0 );
		$out     = array( 'tone' => 'warn', 'title' => '', 'text' => '', 'steps' => array(), 'buttons' => array() );
		$contact = array( __( 'Ask us for help', 'wpzoom-ai-connect' ), self::CONTACT_URL, false );
		$code    = $status ? ' ' . sprintf( /* translators: %d: HTTP status code, like 403 */ __( '(error %d)', 'wpzoom-ai-connect' ), $status ) : '';

		switch ( $found['result'] ) {
			case 'ok':
			case 'guests_off':
				return self::next_step( 'guests_off' === $found['result'] ) + $out;

			case 'local':
				$out['title'] = __( 'This site is on your computer', 'wpzoom-ai-connect' );
				$out['text']  = sprintf( /* translators: %s: site address, like localhost/wp */ __( '%s runs on your computer or a private network, so Claude and ChatGPT can\'t reach it. Use AI Connect on a site that is online; a staging site works.', 'wpzoom-ai-connect' ), $host );
				break;

			case 'no_https':
				$out['title'] = __( 'Your site needs HTTPS first', 'wpzoom-ai-connect' );
				$out['text']  = __( 'The address of your site starts with http://. The connection uses a password, so it needs https://.', 'wpzoom-ai-connect' );
				$out['steps'] = array(
					__( 'Switch on the free SSL certificate in your hosting panel, or ask your host to do it.', 'wpzoom-ai-connect' ),
					__( 'In WordPress, open Tools → Site Health and follow "Update your site to use HTTPS".', 'wpzoom-ai-connect' ),
					__( 'Come back and connect.', 'wpzoom-ai-connect' ),
				);
				$out['buttons'][] = array( __( 'Open Site Health', 'wpzoom-ai-connect' ), admin_url( 'site-health.php' ), true );
				break;

			case 'app_passwords':
				$by           = ( $found['by'] ?? '' ) ?: self::password_blocker();
				$out['title'] = __( 'Application passwords are switched off', 'wpzoom-ai-connect' );
				$out['text']  = __( 'WordPress lets apps sign in with a password made just for them. Something on this site switched that off, usually a security plugin.', 'wpzoom-ai-connect' );
				if ( 'wordfence' === $by ) {
					$out['steps']     = array(
						__( 'Open Wordfence → All Options → Brute Force Protection → Additional Options.', 'wpzoom-ai-connect' ),
						__( 'Untick "Disable WordPress application passwords" and save.', 'wpzoom-ai-connect' ),
						__( 'Come back and connect.', 'wpzoom-ai-connect' ),
					);
					$out['buttons'][] = array( __( 'Open Wordfence options', 'wpzoom-ai-connect' ), admin_url( 'admin.php?page=WordfenceOptions#wf-unified-waf-options-bruteforce' ), true );
				} elseif ( 'solid' === $by ) {
					$out['steps'] = array(
						__( 'Open Solid Security\'s settings and search for "application passwords" or "REST API".', 'wpzoom-ai-connect' ),
						__( 'Allow them, save, then come back and connect.', 'wpzoom-ai-connect' ),
					);
				} else {
					$out['steps'] = array(
						__( 'Look for "application passwords" in your security plugin and allow them.', 'wpzoom-ai-connect' ),
						__( 'Nothing there? Ask your host whether they switch them off.', 'wpzoom-ai-connect' ),
					);
				}
				break;

			case 'browser_check':
				$out['title'] = __( 'Your host blocks apps', 'wpzoom-ai-connect' );
				$out['text']  = __( 'It shows a browser check in front of your site, which apps can\'t pass. Free hosts such as InfinityFree do this, and it can\'t be switched off. AI Connect works once the site is on a host without it; most paid hosts have none.', 'wpzoom-ai-connect' );
				break;

			case 'ssl':
				$out['title']     = __( 'Your SSL certificate has a problem', 'wpzoom-ai-connect' );
				$out['text']      = __( 'Browsers may still open your site, but other servers refuse the certificate. It has usually expired, or was made for another address.', 'wpzoom-ai-connect' );
				$out['steps']     = array(
					sprintf( /* translators: %s: site host */ __( 'In your hosting panel, issue the free SSL certificate again for %s, with and without www.', 'wpzoom-ai-connect' ), wp_parse_url( home_url(), PHP_URL_HOST ) ),
					__( 'Check again here, then connect.', 'wpzoom-ai-connect' ),
				);
				$out['buttons'][] = array( __( 'Test the certificate', 'wpzoom-ai-connect' ), 'https://www.ssllabs.com/ssltest/analyze.html?d=' . rawurlencode( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), true );
				break;

			case 'blocked':
				$out['title'] = __( 'A firewall blocks the connection', 'wpzoom-ai-connect' );
				$out['text']  = sprintf( /* translators: %s: "(error 403)" or nothing */ __( 'Your site turned our server away %s. That is your host\'s firewall, a security plugin or Cloudflare, not WordPress.', 'wpzoom-ai-connect' ), trim( $code ) );
				$out['steps'] = array(
					__( 'In your security plugin or Cloudflare, allow requests to /wp-json/.', 'wpzoom-ai-connect' ),
					__( 'Nothing there? Send your host this line: "Please allow requests to /wp-json/ from the user agent WPZOOM-AI-Connect. They come from Cloudflare\'s network."', 'wpzoom-ai-connect' ),
					__( 'Check again here, then connect.', 'wpzoom-ai-connect' ),
				);
				break;

			case 'not_found':
			case 'not_wordpress':
				$out['title']     = __( 'The WordPress REST API doesn\'t answer', 'wpzoom-ai-connect' );
				$out['text']      = __( 'AI apps talk to WordPress through its REST API. From outside, yours shows a web page or "not found" instead.', 'wpzoom-ai-connect' );
				$out['steps']     = array(
					__( 'Open Settings → Permalinks and press Save Changes once. That often fixes it.', 'wpzoom-ai-connect' ),
					__( 'Still the same? Look for "REST API" or "coming soon" in your security, cache and maintenance plugins, and allow it.', 'wpzoom-ai-connect' ),
					__( 'Check again here, then connect.', 'wpzoom-ai-connect' ),
				);
				$out['buttons'][] = array( __( 'Open Permalinks', 'wpzoom-ai-connect' ), admin_url( 'options-permalink.php' ), true );
				break;

			case 'error':
				$out['title']     = __( 'Your site answered with an error', 'wpzoom-ai-connect' );
				$out['text']      = sprintf( /* translators: %s: "(error 500)" or nothing */ __( 'WordPress\'s REST API failed %s. Another plugin or the theme usually causes this.', 'wpzoom-ai-connect' ), trim( $code ) );
				$out['steps']     = array(
					__( 'Open Tools → Site Health and look for a REST API error.', 'wpzoom-ai-connect' ),
					__( 'Your host\'s error log names the plugin behind it.', 'wpzoom-ai-connect' ),
				);
				$out['buttons'][] = array( __( 'Open Site Health', 'wpzoom-ai-connect' ), admin_url( 'site-health.php' ), true );
				break;

			case 'down':
			case 'no_answer':
				$out['title'] = __( 'Our server could not reach your site', 'wpzoom-ai-connect' );
				$out['text']  = __( 'It did not answer in time. The server may be busy, or the host\'s firewall ignores requests from outside.', 'wpzoom-ai-connect' );
				$out['steps'] = array(
					__( 'Check again in a few minutes.', 'wpzoom-ai-connect' ),
					__( 'Still the same? Ask your host whether they block requests from Cloudflare\'s network.', 'wpzoom-ai-connect' ),
				);
				break;

			case 'too_many':
				$out['tone']  = 'info';
				$out['title'] = __( 'Please wait a minute', 'wpzoom-ai-connect' );
				$out['text']  = __( 'That was a few checks in a row. Try again in a minute.', 'wpzoom-ai-connect' );
				return $out;

			default:
				$out['tone']  = 'info';
				$out['title'] = __( 'The check did not finish', 'wpzoom-ai-connect' );
				$out['text']  = __( 'Your site could not reach mcp.wpzoom.com, or got no clear answer. If this keeps happening, your host may block outgoing requests.', 'wpzoom-ai-connect' );
		}
		$out['buttons'][] = $contact;
		return $out;
	}

	/** Nothing stands in the way: what is left to do, by how far setup got. */
	private static function next_step( bool $guests_off ): array {
		$connections = WPZOOM_AI_Admin::connections();
		$contact     = array( __( 'Ask us for help', 'wpzoom-ai-connect' ), self::CONTACT_URL, false );
		if ( ! $connections ) {
			return array(
				'tone'    => 'ok',
				'title'   => __( 'Your site is ready to connect', 'wpzoom-ai-connect' ),
				'text'    => $guests_off
					? __( 'A plugin closes the REST API to visitors, but the connection signs in, so it should work. If it doesn\'t, allow the REST API in that plugin.', 'wpzoom-ai-connect' )
					: __( 'Nothing blocks it. It takes about a minute:', 'wpzoom-ai-connect' ),
				'steps'   => array(
					__( 'Press Connect this site and enter your email. We send you a 6-digit code.', 'wpzoom-ai-connect' ),
					__( 'WordPress asks whether to give WPZOOM AI Connect access. Press "Yes, I approve of this connection".', 'wpzoom-ai-connect' ),
					__( 'Add WPZOOM to Claude or ChatGPT with the button you see next, using the same email.', 'wpzoom-ai-connect' ),
				),
				'buttons' => array( array( __( 'Connect this site', 'wpzoom-ai-connect' ), WPZOOM_AI_Admin::connect_url(), true ), $contact ),
			);
		}
		$account = (string) ( $connections[0]['account'] ?? '' );
		return array(
			'tone'    => 'ok',
			'title'   => WPZOOM_AI_Scope::last_ai_call( $connections ) ? __( 'Your site is connected and answers', 'wpzoom-ai-connect' ) : __( 'Your site is connected, one step is left', 'wpzoom-ai-connect' ),
			'text'    => __( 'This site is done. Your AI app has to be connected to WPZOOM too:', 'wpzoom-ai-connect' ),
			'steps'   => array(
				__( 'Add WPZOOM to Claude or ChatGPT with the buttons below.', 'wpzoom-ai-connect' ),
				'' !== $account
					? sprintf( /* translators: %s: WPZOOM account email */ __( 'When it asks you to sign in to WPZOOM, use %s.', 'wpzoom-ai-connect' ), $account )
					: __( 'When it asks you to sign in to WPZOOM, use the same email as for this site.', 'wpzoom-ai-connect' ),
				__( 'Start a new chat and say: list my sites. In ChatGPT, type @WPZOOM first.', 'wpzoom-ai-connect' ),
			),
			'buttons' => array( array( __( 'Add to Claude', 'wpzoom-ai-connect' ), WPZOOM_AI_Admin::CLAUDE_DIRECTORY_URL, true ), array( __( 'Add to ChatGPT', 'wpzoom-ai-connect' ), WPZOOM_AI_Admin::CHATGPT_PLUGIN_URL, true ), $contact ),
		);
	}

	/** An explanation as HTML. */
	public static function html( array $say ): string {
		$out = '<div class="wzai-reach__say wzai-reach__say--' . esc_attr( $say['tone'] ) . '"><p class="wzai-reach__title">' . esc_html( $say['title'] ) . '</p><p>' . esc_html( $say['text'] ) . '</p>';
		if ( $say['steps'] ) {
			$out .= '<ol><li>' . implode( '</li><li>', array_map( 'esc_html', $say['steps'] ) ) . '</li></ol>';
		}
		if ( $say['buttons'] ) {
			$out .= '<p class="wzai-reach__buttons">';
			foreach ( $say['buttons'] as $button ) {
				$same = 0 === strpos( $button[1], WPZOOM_AI_Admin::CONNECTOR_ORIGIN . '/connect' );
				$out .= '<a class="button' . ( $button[2] ? ' button-primary' : '' ) . '" href="' . esc_url( $button[1] ) . '"' . ( $same ? '' : ' target="_blank" rel="noopener"' ) . '>' . esc_html( $button[0] ) . '</a> ';
			}
			$out .= '</p>';
		}
		return $out . '</div>';
	}

	/**
	 * The whole box: the explanation when this site already knows the answer, else the button that asks from outside.
	 * Connected but never used by an AI counts as known: the missing step is in the AI app.
	 */
	public static function render(): void {
		$known  = self::local_result();
		$unused = WPZOOM_AI_Admin::connections() && ! WPZOOM_AI_Scope::last_ai_call( WPZOOM_AI_Admin::connections() );
		echo '<div class="wzai-reach" data-wzai-reach>';
		if ( '' !== $known || $unused ) {
			echo wp_kses_post( self::html( self::explain( array( 'result' => '' !== $known ? $known : 'ok' ) ) ) );
		} else {
			echo '<p class="wzai-reach__ask"><button type="button" class="button" data-wzai-check>' . esc_html__( 'Check my site', 'wpzoom-ai-connect' ) . '</button> <span>' . esc_html__( 'Finds what blocks the connection. Our server (mcp.wpzoom.com) gets this site\'s address and tries to reach it.', 'wpzoom-ai-connect' ) . '</span></p><div data-wzai-said aria-live="polite"></div>';
		}
		echo '</div>';
	}

	/** The button: one check, its explanation, and the bare result for the survey. */
	public static function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( null, 403 );
		}
		$known = self::local_result();
		$found = '' !== $known ? array( 'result' => $known ) : self::outside();
		wp_send_json_success( array(
			'result' => trim( $found['result'] . ' ' . ( ! empty( $found['status'] ) ? $found['status'] : '' ) ),
			'html'   => self::html( self::explain( $found ) ),
		) );
	}
}
