<?php
/**
 * AI Connect → Vibe-code: what custom features are, some ideas, and the way to the page that builds them. Shown until
 * the WPZOOM AI Custom Features add-on is active on this site; its own screen (Custom Features) takes over then.
 *
 * This screen installs nothing. The add-on comes from mcp.wpzoom.com, so the owner presses Install there
 * (WPZOOM_AI_Addon): a wordpress.org plugin may not install software from elsewhere inside wp-admin.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Vibe_Code {

	const PAGE       = 'wpzoom-ai-vibe-code';
	const ADDON_PAGE = 'wpzoom-ai-features';

	/** The tags the drawn previews on this screen and SEO use. */
	const PREVIEW_HTML = array(
		'div'  => array( 'class' => true ),
		'span' => array( 'class' => true ),
		'i'    => array( 'class' => true ),
		'b'    => array(),
		'em'   => array( 'class' => true ),
		'p'    => array(),
	);

	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Adds the screen under AI Connect's menu. Called by WPZOOM_AI_Admin::add_page(), for those who may see it. */
	public static function add_page(): void {
		if ( is_plugin_active( WPZOOM_AI_Addon::FILE ) ) {
			// Back on this tab after installing the add-on: its screen is the one to see now.
			if ( self::is_current() ) {
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::ADDON_PAGE ) );
				exit;
			}
			return;
		}
		add_submenu_page( WPZOOM_AI_Admin::PAGE, __( 'Vibe-code', 'wpzoom-ai-connect' ), __( 'Vibe-code', 'wpzoom-ai-connect' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/** Whether this screen is the one being opened. */
	public static function is_current(): bool {
		return isset( $_GET['page'] ) && self::PAGE === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** Whether this screen or SEO is being opened: both share one stylesheet and leave out other plugins' notices. */
	public static function is_intro_page(): bool {
		return self::is_current() || ( isset( $_GET['page'] ) && WPZOOM_AI_SEO_Page::PAGE === $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** The WPZOOM account this site is connected to, when the connection says so. */
	public static function account( array $connections ): string {
		return (string) ( array_values( array_filter( array_column( $connections, 'account' ) ) )[0] ?? '' );
	}

	/** Where to read about custom features: this screen, or the add-on's once it is active. */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . ( is_plugin_active( WPZOOM_AI_Addon::FILE ) ? self::ADDON_PAGE : self::PAGE ) );
	}

	public static function enqueue(): void {
		if ( ! self::is_intro_page() ) {
			return;
		}
		wp_enqueue_style( 'wpzoom-ai-admin', plugins_url( 'assets/admin/wpzoom-ai.css', WPZOOM_AI_CONNECT_FILE ), array(), WPZOOM_AI_CONNECT_VERSION );
		wp_enqueue_style( 'wpzoom-ai-intro-pages', plugins_url( 'assets/admin/intro-pages.css', WPZOOM_AI_CONNECT_FILE ), array( 'wpzoom-ai-admin' ), WPZOOM_AI_CONNECT_VERSION );
	}

	/** @return array[] Ideas with a drawn preview: each title, text and the preview's markup (fixed, not user input). */
	private static function ideas(): array {
		$line = static function ( int ...$widths ): string {
			return implode( '', array_map( static function ( $w ) {
				return '<i class="wzvc-line wzvc-line--' . (int) $w . '"></i>';
			}, $widths ) );
		};
		return array(
			array(
				__( 'Before and after slider', 'wpzoom-ai-connect' ),
				__( 'Two photos on top of each other, with a handle to drag between them.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-ba"><span>' . esc_html__( 'Before', 'wpzoom-ai-connect' ) . '</span><span>' . esc_html__( 'After', 'wpzoom-ai-connect' ) . '</span><i></i></div>',
			),
			array(
				__( 'Open now badge', 'wpzoom-ai-connect' ),
				__( 'Tells visitors if you are open, from your opening hours and holidays.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page"><div class="wzvc-row"><b>' . esc_html__( 'Corner Café', 'wpzoom-ai-connect' ) . '</b><em class="wzvc-open">' . esc_html__( 'Open until 18:00', 'wpzoom-ai-connect' ) . '</em></div>' . $line( 80, 90, 50 ) . '</div>',
			),
			array(
				__( 'Quote calculator', 'wpzoom-ai-connect' ),
				__( 'Visitors pick what they need, see an estimate and send you the request.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page"><div class="wzvc-fields"><span>' . esc_html__( 'Rooms', 'wpzoom-ai-connect' ) . ' <b>3</b></span><span>' . esc_html__( 'Windows', 'wpzoom-ai-connect' ) . ' <b>8</b></span></div><p>' . esc_html__( 'Estimate', 'wpzoom-ai-connect' ) . ' <b>$240</b></p><em class="wzvc-button">' . esc_html__( 'Send this quote', 'wpzoom-ai-connect' ) . '</em></div>',
			),
			array(
				__( 'Announcement bar', 'wpzoom-ai-connect' ),
				__( 'A message above your header, with a link and an end date.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-bar">' . esc_html__( 'Winter sale: 20% off until Sunday', 'wpzoom-ai-connect' ) . '</div><div class="wzvc-page">' . $line( 50, 90, 80, 60 ) . '</div>',
			),
			array(
				__( 'Table of contents', 'wpzoom-ai-connect' ),
				__( 'Made from the headings of your long posts, with links to each part.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page"><b>' . esc_html__( 'How to repot a plant', 'wpzoom-ai-connect' ) . '</b><div class="wzvc-toc"><span>' . esc_html__( 'What you need', 'wpzoom-ai-connect' ) . '</span><span>' . esc_html__( 'Choosing a pot', 'wpzoom-ai-connect' ) . '</span><span>' . esc_html__( 'Step by step', 'wpzoom-ai-connect' ) . '</span></div></div>',
			),
			array(
				__( 'Coming soon mode', 'wpzoom-ai-connect' ),
				__( 'A holding page with a countdown while you work on the site.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-soon"><b>' . esc_html__( 'We open soon', 'wpzoom-ai-connect' ) . '</b><span>3 d 04 h 12 m</span></div>',
			),
		);
	}

	public static function render(): void {
		$addon       = WPZOOM_AI_Addon::status();
		$connections = WPZOOM_AI_Admin::connections();
		$account     = self::account( $connections );
		$build       = WPZOOM_AI_Admin::account_url( 'features' );
		?>
		<div class="wrap wzai wzvc">
			<div class="wzai-main">
				<hr class="wp-header-end">
				<section class="wzai-hero">
					<h1><?php esc_html_e( 'Vibe-code a feature for your site', 'wpzoom-ai-connect' ); ?></h1>
					<p class="wzvc-lead"><?php esc_html_e( 'Describe something your site is missing, in your own words. AI writes it as a small plugin made for this site, and you switch it on when you like it.', 'wpzoom-ai-connect' ); ?></p>
					<div class="wzai-hero__actions">
						<?php if ( ! $connections ) : ?>
							<a class="wzai-btn wzai-btn--primary wzai-btn--lg" href="<?php echo esc_url( WPZOOM_AI_Admin::tab_url( 'start' ) ); ?>"><?php esc_html_e( 'Connect this site first', 'wpzoom-ai-connect' ); ?></a>
						<?php elseif ( $addon['installed'] && current_user_can( 'activate_plugin', WPZOOM_AI_Addon::FILE ) ) : ?>
							<a class="wzai-btn wzai-btn--primary wzai-btn--lg" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( WPZOOM_AI_Addon::FILE ) ), 'activate-plugin_' . WPZOOM_AI_Addon::FILE ) ); ?>"><?php esc_html_e( 'Activate the Custom Features add-on', 'wpzoom-ai-connect' ); ?></a>
						<?php else : ?>
							<a class="wzai-btn wzai-btn--primary wzai-btn--lg" href="<?php echo esc_url( $build ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Build a feature', 'wpzoom-ai-connect' ); ?> <span aria-hidden="true">&nearr;</span></a>
						<?php endif; ?>
					</div>
					<p class="wzvc-note"><?php
						if ( ! $connections ) {
							esc_html_e( 'It is free and takes a minute. Then come back here.', 'wpzoom-ai-connect' );
						} elseif ( $addon['installed'] ) {
							esc_html_e( 'The add-on is on this site but switched off.', 'wpzoom-ai-connect' );
						} else {
							echo '' !== $account
								? sprintf( /* translators: %s: WPZOOM account email */ esc_html__( 'Your first feature is free. Opens mcp.wpzoom.com: sign in as %s.', 'wpzoom-ai-connect' ), '<strong>' . esc_html( $account ) . '</strong>' )
								: esc_html__( 'Your first feature is free. Opens mcp.wpzoom.com: sign in with the email you connected this site with.', 'wpzoom-ai-connect' );
						}
					?></p>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head"><h2><?php esc_html_e( 'How it works', 'wpzoom-ai-connect' ); ?></h2></div>
					<ol class="wzvc-steps">
						<li><strong><?php esc_html_e( 'Add the free add-on', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'The first time, press "Install the add-on" on mcp.wpzoom.com. It puts WPZOOM AI Custom Features on this site and activates it.', 'wpzoom-ai-connect' ); ?></li>
						<li><strong><?php esc_html_e( 'Describe the feature', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'Write what you want or pick a ready-made idea. You can also ask for it in Claude or ChatGPT.', 'wpzoom-ai-connect' ); ?></li>
						<li><strong><?php esc_html_e( 'Switch it on', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'Read what it does, switch it on, and ask for changes until it is right.', 'wpzoom-ai-connect' ); ?></li>
					</ol>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head">
						<h2><?php esc_html_e( 'Ideas to start with', 'wpzoom-ai-connect' ); ?></h2>
						<?php if ( $connections ) : ?>
							<a href="<?php echo esc_url( $build ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See all ideas', 'wpzoom-ai-connect' ); ?></a>
						<?php endif; ?>
					</div>
					<ul class="wzai-grid wzai-grid--3 wzvc-ideas">
						<?php foreach ( self::ideas() as $idea ) : ?>
							<li>
								<div class="wzvc-thumb" aria-hidden="true"><?php echo wp_kses( $idea[2], self::PREVIEW_HTML ); ?></div>
								<h3><?php echo esc_html( $idea[0] ); ?></h3>
								<p><?php echo esc_html( $idea[1] ); ?></p>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head"><h2><?php esc_html_e( 'You stay in control', 'wpzoom-ai-connect' ); ?></h2></div>
					<ul class="wzvc-facts">
						<li><?php esc_html_e( 'Nothing runs until you switch it on. The AI cannot do that for you.', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'Every version gets a security review first. One with a serious problem cannot be switched on.', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'Your site is tested when you switch a feature on. If it breaks, the feature goes off again or back to the version before.', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'You can read the code, go back to an older version or remove a feature at any time.', 'wpzoom-ai-connect' ); ?></li>
					</ul>
					<p class="wzvc-note"><?php esc_html_e( 'Free includes one feature. AI Connect Plus and Pro include more.', 'wpzoom-ai-connect' ); ?> <a href="<?php echo esc_url( WPZOOM_AI_Admin::CONNECTOR_ORIGIN . '/plan' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the plans', 'wpzoom-ai-connect' ); ?></a></p>
				</section>
			</div>
		</div>
		<?php
	}
}
