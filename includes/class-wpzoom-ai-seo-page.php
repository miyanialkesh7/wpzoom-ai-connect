<?php
/**
 * AI Connect → SEO: what the SEO page on mcp.wpzoom.com shows about this site, and the way to it. The numbers come
 * from the owner's Google Search Console and stay on mcp.wpzoom.com; nothing is read or loaded here. The previews are
 * drawn examples.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_SEO_Page {

	const PAGE = 'wpzoom-ai-seo';

	/** Called by WPZOOM_AI_Admin::add_page(), for those who may see AI Connect. */
	public static function add_page(): void {
		add_submenu_page( WPZOOM_AI_Admin::PAGE, __( 'SEO', 'wpzoom-ai-connect' ), __( 'SEO', 'wpzoom-ai-connect' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/** @return array[] What the page shows: each title, icon, text and a drawn preview (fixed markup, not user input). */
	private static function parts(): array {
		$row = static function ( string $icon, string $left, string $right, string $kind = '' ): string {
			return '<p><span>' . WPZOOM_AI_Admin::icon( $icon ) . esc_html( $left ) . '</span><em' . ( $kind ? ' class="wzvc-' . esc_attr( $kind ) . '"' : '' ) . '>' . esc_html( $right ) . '</em></p>';
		};
		return array(
			array(
				__( 'What people search', 'wpzoom-ai-connect' ),
				'search',
				__( 'The words that bring people to you, and where you stand on Google for each.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page wzvc-rows">' . $row( 'search', __( 'bakery near me', 'wpzoom-ai-connect' ), '4' ) . $row( 'search', __( 'sourdough bread', 'wpzoom-ai-connect' ), '7' ) . $row( 'search', __( 'birthday cake order', 'wpzoom-ai-connect' ), '12' ) . '</div>',
			),
			array(
				__( 'What to fix first', 'wpzoom-ai-connect' ),
				'tasks',
				__( 'Pages that are slipping and searches where you are close to the first page.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page wzvc-rows">' . $row( 'page', __( 'Birthday cakes', 'wpzoom-ai-connect' ), __( 'Fewer clicks', 'wpzoom-ai-connect' ), 'bad' ) . $row( 'page', __( 'Our breads', 'wpzoom-ai-connect' ), __( 'Almost on page 1', 'wpzoom-ai-connect' ), 'warn' ) . $row( 'page', __( 'Opening hours', 'wpzoom-ai-connect' ), __( 'Doing well', 'wpzoom-ai-connect' ), 'good' ) . '</div>',
			),
			array(
				__( 'Site health', 'wpzoom-ai-connect' ),
				'pulse',
				__( 'Your pages are read every week for problems such as missing titles and slow loading.', 'wpzoom-ai-connect' ),
				'<div class="wzvc-page wzvc-rows">' . $row( 'heading', __( 'Titles', 'wpzoom-ai-connect' ), __( 'Good', 'wpzoom-ai-connect' ), 'good' ) . $row( 'text', __( 'Descriptions', 'wpzoom-ai-connect' ), __( '3 missing', 'wpzoom-ai-connect' ), 'warn' ) . $row( 'gauge', __( 'Speed', 'wpzoom-ai-connect' ), __( 'Good', 'wpzoom-ai-connect' ), 'good' ) . '</div>',
			),
		);
	}

	public static function render(): void {
		$connections = WPZOOM_AI_Admin::connections();
		$account     = WPZOOM_AI_Vibe_Code::account( $connections );
		$open        = WPZOOM_AI_Admin::account_url( 'seo' );
		?>
		<div class="wrap wzai wzvc">
			<div class="wzai-main">
				<hr class="wp-header-end">
				<section class="wzai-hero wzvc-split">
					<div>
						<h1><?php esc_html_e( 'See how people find you on Google', 'wpzoom-ai-connect' ); ?></h1>
						<p class="wzvc-lead"><?php esc_html_e( 'Connect Google Search Console and see what people search to reach this site, which pages are slipping and what to fix first. Then let your AI help you fix it.', 'wpzoom-ai-connect' ); ?></p>
						<div class="wzai-hero__actions">
							<?php if ( $connections ) : ?>
								<a class="wzai-btn wzai-btn--primary wzai-btn--lg" href="<?php echo esc_url( $open ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open SEO', 'wpzoom-ai-connect' ); ?> <span aria-hidden="true">&nearr;</span></a>
							<?php else : ?>
								<a class="wzai-btn wzai-btn--primary wzai-btn--lg" href="<?php echo esc_url( WPZOOM_AI_Admin::tab_url( 'start' ) ); ?>"><?php esc_html_e( 'Connect this site first', 'wpzoom-ai-connect' ); ?></a>
							<?php endif; ?>
						</div>
						<p class="wzvc-note"><?php
							if ( ! $connections ) {
								esc_html_e( 'It is free and takes a minute. Then come back here.', 'wpzoom-ai-connect' );
							} else {
								echo '' !== $account
									? sprintf( /* translators: %s: WPZOOM account email */ esc_html__( 'Free to use. Opens mcp.wpzoom.com: sign in as %s.', 'wpzoom-ai-connect' ), '<strong>' . esc_html( $account ) . '</strong>' )
									: esc_html__( 'Free to use. Opens mcp.wpzoom.com: sign in with the email you connected this site with.', 'wpzoom-ai-connect' );
							}
						?></p>
					</div>
					<figure class="wzvc-chart">
						<figcaption><?php esc_html_e( 'Clicks from Google, an example', 'wpzoom-ai-connect' ); ?></figcaption>
						<svg viewBox="0 0 360 150" aria-hidden="true" focusable="false">
							<path d="M0 37.5H360M0 75H360M0 112.5H360" fill="none" stroke="#e6e9ec"/>
							<path d="M0 122 L45 116 L90 119 L135 100 L180 94 L225 72 L270 64 L315 40 L360 26 V150 H0 Z" fill="#3496ff" fill-opacity=".1"/>
							<path d="M0 122 L45 116 L90 119 L135 100 L180 94 L225 72 L270 64 L315 40 L360 26" fill="none" stroke="#3496ff" stroke-width="2.5" stroke-linejoin="round"/>
							<circle cx="180" cy="94" r="5" fill="#fff" stroke="#242628" stroke-width="2"/>
						</svg>
						<p><?php esc_html_e( 'The dot marks a page your AI changed, so you can see what helped.', 'wpzoom-ai-connect' ); ?></p>
					</figure>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head"><h2><?php esc_html_e( 'What you see', 'wpzoom-ai-connect' ); ?></h2></div>
					<ul class="wzai-grid wzai-grid--3 wzvc-ideas">
						<?php foreach ( self::parts() as $part ) : ?>
							<li>
								<div class="wzvc-thumb" aria-hidden="true"><?php echo wp_kses( $part[3], WPZOOM_AI_Admin::allowed_html() ); ?></div>
								<h3><?php echo wp_kses( WPZOOM_AI_Admin::icon( $part[1] ), WPZOOM_AI_Admin::allowed_html() ); ?><?php echo esc_html( $part[0] ); ?></h3>
								<p><?php echo esc_html( $part[2] ); ?></p>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head"><h2><?php esc_html_e( 'How it works', 'wpzoom-ai-connect' ); ?></h2></div>
					<ol class="wzvc-steps">
						<li><strong><?php esc_html_e( 'Connect Google Search Console', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'Once, with the Google account that has this site in it. WPZOOM can read the numbers, not change anything in your Google account.', 'wpzoom-ai-connect' ); ?></li>
						<li><strong><?php esc_html_e( 'See what to do', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'The most important things come first, in plain words.', 'wpzoom-ai-connect' ); ?></li>
						<li><strong><?php esc_html_e( 'Let your AI help', 'wpzoom-ai-connect' ); ?></strong> <?php esc_html_e( 'Most come with a sentence to send to Claude or ChatGPT, which then makes the change with you.', 'wpzoom-ai-connect' ); ?></li>
					</ol>
				</section>

				<section class="wzai-section">
					<div class="wzai-section__head"><h2><?php esc_html_e( 'Good to know', 'wpzoom-ai-connect' ); ?></h2></div>
					<ul class="wzvc-facts">
						<li><?php
							printf(
								/* translators: %s: link to Google Search Console */
								esc_html__( 'This site needs to be in %s, which is free. A new site can take a few weeks to show numbers.', 'wpzoom-ai-connect' ),
								'<a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a>'
							);
						?></li>
						<li><?php esc_html_e( 'It works next to your SEO plugin and does not replace it.', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'The numbers are Google\'s own and run two to three days behind.', 'wpzoom-ai-connect' ); ?></li>
						<li><?php esc_html_e( 'You can disconnect Google at any time.', 'wpzoom-ai-connect' ); ?></li>
					</ul>
					<p class="wzvc-note"><?php esc_html_e( 'Free shows your top searches and pages. AI Connect Plus and Pro show all of them, plus competitors and what ChatGPT and Google\'s AI say about your topics.', 'wpzoom-ai-connect' ); ?> <a href="<?php echo esc_url( WPZOOM_AI_Admin::CONNECTOR_ORIGIN . '/plan' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the plans', 'wpzoom-ai-connect' ); ?></a></p>
				</section>
			</div>
		</div>
		<?php
	}
}
