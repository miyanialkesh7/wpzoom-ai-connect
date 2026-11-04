<?php
/**
 * Registers the second wave of wpzoom/* abilities: starter sites, the AI section catalog, content
 * (portfolio, forms, recipes), license and diagnostics, and background job status.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpzoom_ai_connect_register_more_abilities() {
	$any    = array( 'string', 'number', 'integer', 'boolean', 'object', 'array', 'null' );
	$object = array( 'type' => 'object', 'additionalProperties' => true );
	$meta   = static function ( bool $readonly, bool $idempotent, bool $destructive = false ): array {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'annotations'  => array( 'readonly' => $readonly, 'destructive' => $destructive, 'idempotent' => $idempotent ),
			'mcp'          => array( 'public' => true ),
		);
	};
	$can = static function ( string $cap ) {
		return static function () use ( $cap ) {
			return current_user_can( $cap );
		};
	};
	$input = static function ( array $properties, array $required = array() ): array {
		$schema = array( 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false );
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	};
	$str = static function ( string $description, array $extra = array() ): array {
		return array_merge( array( 'type' => 'string', 'description' => $description ), $extra );
	};
	$page_target = array(
		'page_id'        => array( 'type' => 'integer', 'description' => 'Existing page to add to.' ),
		'new_page_title' => $str( 'Create a new draft page with this title instead of using page_id.' ),
		'position'       => array( 'type' => 'string', 'enum' => array( 'append', 'prepend' ), 'default' => 'append' ),
	);

	/* ----- jobs ----- */

	wp_register_ability( 'wpzoom/job-status', array(
		'label'               => 'Background job status',
		'description'         => 'Progress and result of a background job started by wpzoom/import-demo or wpzoom/build-page: status (queued, running, done, failed), phase, percent, recent messages and the final result with page links.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array( 'job_id' => $str( 'The job id returned when the job was started.' ) ), array( 'job_id' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			$job = WPZOOM_AI_Jobs::get( (string) ( $in['job_id'] ?? '' ) );
			return $job && WPZOOM_AI_Jobs::can_view( $job ) ? WPZOOM_AI_Jobs::describe( $job ) : new WP_Error( 'wpzoom_job_not_found', 'No such job.' );
		},
		'permission_callback' => static function ( $in = null ) {
			if ( ! current_user_can( 'edit_pages' ) ) {
				return false;
			}
			$job = is_array( $in ) && isset( $in['job_id'] ) ? WPZOOM_AI_Jobs::get( (string) $in['job_id'] ) : null;
			// Unknown ids fall through to the "No such job" error; a job someone else started is not shown.
			return ! $job || WPZOOM_AI_Jobs::can_view( $job );
		},
		'meta'                => $meta( true, true ),
	) );

	/* ----- starter sites ----- */

	wp_register_ability( 'wpzoom/list-demos', array(
		'label'               => 'List starter sites',
		'description'         => 'The ready-made starter sites (demos) that can be imported into this site in one step: name, id, page builder (blocks or Elementor), categories, preview URL and the plugins each needs. Also shows which demo is already imported. Needs the Inspiro Starter Sites plugin. On Inspiro Premium it returns where the theme\'s own Demo Importer is instead, because Premium demos are imported there by the user.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array() ),
		'output_schema'       => $object,
		'execute_callback'    => static function () {
			return WPZOOM_AI_Starter_Sites::list_demos();
		},
		'permission_callback' => $can( 'import' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/import-demo', array(
		'label'               => 'Import a starter site',
		'description'         => 'Imports a starter site (pages, posts, images, menus, widgets, theme settings, homepage) in the background. Does not install or activate plugins: if the demo needs plugins that are not active, it returns them so the user can install them from the WordPress dashboard first. Adds content, never deletes existing content. ALWAYS get the user\'s explicit confirmation first, then call with confirm: true. Returns a job id to poll with wpzoom/job-status. Not available on Inspiro Premium: there the user imports demos from the theme\'s Demo Importer.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'demo'            => $str( 'Demo id (or index, or exact name) from wpzoom/list-demos.' ),
			'confirm'         => array( 'type' => 'boolean', 'description' => 'Must be true. Set only after the user confirmed they want this demo imported into this site.' ),
			'skip_missing_plugins' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Import even though some plugins the demo needs are not active (parts of the demo may not display). Only after the user agreed.' ),
		), array( 'demo', 'confirm' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::import_demo( (array) $in );
		},
		'permission_callback' => $can( 'import' ),
		'meta'                => $meta( false, false, true ),
	) );

	/* ----- WPZOOM AI account ----- */

	wp_register_ability( 'wpzoom/ai-status', array(
		'label'               => 'WPZOOM AI status',
		'description'         => 'Whether this site can use WPZOOM AI generation (page building): connected or not, licensed, remaining free generations, and how to connect.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array() ),
		'output_schema'       => $object,
		'execute_callback'    => static function () {
			return WPZOOM_AI_Starter_Sites::ai_status();
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/connect-ai', array(
		'label'               => 'Connect WPZOOM AI (step 1)',
		'description'         => 'Registers this site for free WPZOOM AI generations with the user\'s email. Ask the user for their email and for consent to receive a verification code, then call this; a 6-digit code is emailed. Follow with wpzoom/verify-ai-code. Not needed on Inspiro Premium sites with an active license.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'email'   => $str( 'The user\'s email address.', array( 'format' => 'email' ) ),
			'consent' => array( 'type' => 'boolean', 'description' => 'True when the user agreed to receive the code (and occasional WPZOOM emails).' ),
		), array( 'email' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::connect_ai( (array) $in );
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( false, true ),
	) );

	wp_register_ability( 'wpzoom/verify-ai-code', array(
		'label'               => 'Connect WPZOOM AI (step 2)',
		'description'         => 'Completes the WPZOOM AI registration with the 6-digit code the user received by email after wpzoom/connect-ai.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array( 'code' => $str( 'The 6-digit code from the email.' ) ), array( 'code' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::verify_ai_code( (array) $in );
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( false, true ),
	) );

	/* ----- section catalog ----- */

	wp_register_ability( 'wpzoom/list-sections', array(
		'label'               => 'List design sections (catalog)',
		'description'         => 'The on-design section catalog for building pages: hero, about, services, features, pricing, testimonials, team, FAQ, stats, gallery, contact, call to action and more, each with an id, role, tone (light/dark), description and whether it is available on this site. Use the ids with wpzoom/insert-sections (instant, example copy) or wpzoom/plan-page and wpzoom/build-page (AI-written copy). Needs Inspiro Starter Sites.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'search'              => $str( 'Filter by words in the id, role or description.' ),
			'role'                => $str( 'Only sections with this role (e.g. hero, services, pricing, faq, contact).' ),
			'include_unavailable' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Also list locked (Premium) sections and ones whose requirements this site lacks.' ),
		) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::list_sections( (array) $in );
		},
		'permission_callback' => $can( 'edit_pages' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/insert-sections', array(
		'label'               => 'Insert design sections',
		'description'         => 'Adds one or more catalog sections to a page (or a new draft page) instantly, with the demo\'s example copy and stock photos, optionally with your own headline per section. No AI, no quota. Edit the text afterwards or use wpzoom/build-page for AI-written copy.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array_merge( array(
			'sections' => array(
				'type'        => 'array',
				'description' => 'Section ids from wpzoom/list-sections, in page order. Each item is an id string or {"id": "...", "headline": "..."}.',
				'items'       => array( 'type' => array( 'string', 'object' ), 'properties' => array( 'id' => array( 'type' => 'string' ), 'headline' => array( 'type' => 'string' ) ), 'additionalProperties' => false ),
			),
		), $page_target ), array( 'sections' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::insert_sections( (array) $in );
		},
		'permission_callback' => static function ( $in = null ) {
			return is_array( $in ) && ! empty( $in['page_id'] ) ? current_user_can( 'edit_post', (int) $in['page_id'] ) : current_user_can( 'edit_pages' );
		},
		'meta'                => $meta( false, false ),
	) );

	wp_register_ability( 'wpzoom/plan-page', array(
		'label'               => 'Plan a page with AI',
		'description'         => 'Asks WPZOOM AI to plan a page from a description of the business and the page\'s purpose: it picks catalog sections and writes a headline and brief per section. Free (not metered). Show the plan to the user, then call wpzoom/build-page with it.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'description' => $str( 'What the page is for and who the business is, in a few sentences. The more specific, the better the copy.' ),
			'page_type'   => array( 'type' => 'string', 'enum' => array( 'auto', 'home', 'landing', 'inner', 'sections' ), 'default' => 'auto' ),
			'style'       => array( 'type' => 'string', 'enum' => array( '', 'light', 'dark', 'image', 'minimal' ), 'description' => 'Visual direction.' ),
			'pinned'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Section ids that must be included.' ),
			'avoid'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Section ids to leave out (e.g. from a previous plan).' ),
		), array( 'description' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::plan_page( (array) $in );
		},
		'permission_callback' => $can( 'edit_pages' ),
		// Not readonly: it is a POST so clients can send the description in a body; it changes nothing on the site.
		'meta'                => $meta( false, true ),
	) );

	wp_register_ability( 'wpzoom/build-page', array(
		'label'               => 'Build a page with AI',
		'description'         => 'Builds a complete page from a plan (from wpzoom/plan-page) or straight from a description: WPZOOM AI writes the copy for every section, photos come from Pexels, and the page is created as a draft (or added to an existing page). Uses one AI generation from the site\'s quota. Runs in the background: poll wpzoom/job-status with the returned job id.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array_merge( array(
			'plan'        => array( 'type' => 'object', 'additionalProperties' => true, 'description' => 'The plan object returned by wpzoom/plan-page (sections may be removed).' ),
			'description' => $str( 'Alternative to plan: describe the page and business, and it is planned and built in one go.' ),
			'page_type'   => array( 'type' => 'string', 'enum' => array( 'auto', 'home', 'landing', 'inner', 'sections' ), 'default' => 'auto' ),
			'style'       => array( 'type' => 'string', 'enum' => array( '', 'light', 'dark', 'image', 'minimal' ) ),
		), $page_target ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Starter_Sites::build_page( (array) $in );
		},
		'permission_callback' => $can( 'edit_pages' ),
		'meta'                => $meta( false, false ),
	) );

	/* ----- content ----- */

	wp_register_ability( 'wpzoom/create-portfolio-item', array(
		'label'               => 'Create a portfolio item',
		'description'         => 'Creates a portfolio project (WPZOOM Portfolio or a WPZOOM theme with portfolio support): title, description, categories (created if missing), a featured image from a URL and an optional YouTube/Vimeo video. Draft by default. Tells you which block lists portfolio items on a page.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'title'              => $str( 'Project title.' ),
			'content'            => $str( 'Description: plain text (paragraphs separated by blank lines) or block markup.' ),
			'excerpt'            => $str( 'One or two sentences shown in grids.' ),
			'categories'         => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Portfolio category names.' ),
			'featured_image_url' => $str( 'Image URL to download as the featured image.', array( 'format' => 'uri' ) ),
			'video_url'          => $str( 'YouTube or Vimeo URL shown instead of the image.', array( 'format' => 'uri' ) ),
			'status'             => array( 'type' => 'string', 'enum' => array( 'draft', 'publish' ), 'default' => 'draft' ),
		), array( 'title' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Content::create_portfolio_item( (array) $in );
		},
		'permission_callback' => static function ( $in = null ) {
			// The portfolio post type's own capabilities; categories are checked when they are set. Downloading the
			// featured image creates a Media Library attachment, so it also needs upload_files.
			return WPZOOM_AI_Content::can_create( 'portfolio_item' ) && ( empty( $in['featured_image_url'] ) || current_user_can( 'upload_files' ) );
		},
		'meta'                => $meta( false, false ),
	) );

	wp_register_ability( 'wpzoom/create-form', array(
		'label'               => 'Create a form',
		'description'         => 'Creates a WPZOOM Forms form (contact, quote, booking request, newsletter...) from a list of fields, sets the recipient email and success message, and returns the block to embed it, optionally appending it to a page. Field types: text, name, email, tel, url, number, textarea, select, radio, checkboxes, checkbox, date, hidden, heading, paragraph, divider.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'title'           => $str( 'Form name, e.g. "Contact form".' ),
			'fields'          => array(
				'type'  => 'array',
				'items' => array(
					'type'                 => 'object',
					'properties'           => array(
						'type'          => array( 'type' => 'string', 'enum' => WPZOOM_AI_Content::FORM_FIELD_TYPES ),
						'label'         => array( 'type' => 'string' ),
						'required'      => array( 'type' => 'boolean' ),
						'placeholder'   => array( 'type' => 'string' ),
						'help'          => array( 'type' => 'string' ),
						'options'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'For select, radio and checkboxes.' ),
						'checkbox_text' => array( 'type' => 'string', 'description' => 'For a single checkbox: the text next to it.' ),
						'width'         => array( 'type' => 'string', 'enum' => array( 'full', 'half', 'third', 'two-thirds' ) ),
						'is_subject'    => array( 'type' => 'boolean', 'description' => 'Use this field as the email subject.' ),
					),
					'required'             => array( 'type', 'label' ),
					'additionalProperties' => false,
				),
			),
			'recipient_email' => $str( 'Where submissions are sent (defaults to the site admin email).', array( 'format' => 'email' ) ),
			'subject'         => $str( 'Notification email subject.' ),
			'success_message' => $str( 'Shown after a successful submission.' ),
			'submit_label'    => $str( 'Button text (default "Send").' ),
			'add_to_page_id'  => array( 'type' => 'integer', 'description' => 'Append the form block to this page.' ),
		), array( 'title', 'fields' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Content::create_form( (array) $in );
		},
		'permission_callback' => static function () {
			// Forms are published right away (an unpublished form cannot be embedded).
			$type = get_post_type_object( 'wpzf-form' );
			return $type ? current_user_can( $type->cap->create_posts ) && current_user_can( $type->cap->publish_posts ) : current_user_can( 'publish_posts' );
		},
		'meta'                => $meta( false, false ),
	) );

	wp_register_ability( 'wpzoom/create-recipe', array(
		'label'               => 'Create a recipe',
		'description'         => 'Creates a post (or a Recipe Card recipe) with a complete Recipe Card block: title, summary, image, servings, prep/cook time, calories, course, cuisine, difficulty, keywords, ingredients, steps and notes, with valid Recipe structured data for Google. Draft by default. Needs Recipe Card Blocks by WPZOOM.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array(
			'title'              => $str( 'Recipe name.' ),
			'summary'            => $str( 'Two or three sentences about the dish.' ),
			'intro_content'      => $str( 'Optional text placed above the recipe card (paragraphs).' ),
			'image_url'          => $str( 'Photo URL to download as the recipe image and featured image.', array( 'format' => 'uri' ) ),
			'servings'           => array( 'type' => 'integer' ),
			'prep_time_minutes'  => array( 'type' => 'integer' ),
			'cook_time_minutes'  => array( 'type' => 'integer' ),
			'total_time_minutes' => array( 'type' => 'integer', 'description' => 'Defaults to prep + cook.' ),
			'calories'           => array( 'type' => 'integer' ),
			'course'             => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'cuisine'            => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'difficulty'         => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'e.g. ["Easy"].' ),
			'keywords'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'ingredients'        => array( 'type' => 'array', 'description' => 'Strings like "200 g spaghetti", or {"text": "...", "group": "For the sauce"} to start a group.', 'items' => array( 'type' => array( 'string', 'object' ), 'properties' => array( 'text' => array( 'type' => 'string' ), 'group' => array( 'type' => 'string' ) ), 'additionalProperties' => false ) ),
			'steps'              => array( 'type' => 'array', 'description' => 'Strings, or {"text": "...", "group": "Sauce"} to start a group.', 'items' => array( 'type' => array( 'string', 'object' ), 'properties' => array( 'text' => array( 'type' => 'string' ), 'group' => array( 'type' => 'string' ) ), 'additionalProperties' => false ) ),
			'notes'              => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'post_type'          => array( 'type' => 'string', 'enum' => array( 'post', 'recipe' ), 'default' => 'post', 'description' => '"recipe" stores it in the Recipe Card library to embed in several posts.' ),
			'status'             => array( 'type' => 'string', 'enum' => array( 'draft', 'publish' ), 'default' => 'draft' ),
		), array( 'title', 'ingredients', 'steps' ) ),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Content::create_recipe( (array) $in );
		},
		'permission_callback' => static function ( $in = null ) {
			// The capabilities of the post type the recipe goes into (posts, or the Recipe Card library). Downloading
			// the recipe image creates a Media Library attachment, so it also needs upload_files.
			$type = is_array( $in ) && isset( $in['post_type'] ) && 'recipe' === $in['post_type'] ? 'wpzoom_rcb' : 'post';
			return WPZOOM_AI_Content::can_create( $type ) && ( empty( $in['image_url'] ) || current_user_can( 'upload_files' ) );
		},
		'meta'                => $meta( false, false ),
	) );

	/* ----- license and diagnostics ----- */

	wp_register_ability( 'wpzoom/license-status', array(
		'label'               => 'Theme license status',
		'description'         => 'The WPZOOM theme license: status (valid, expired, inactive...), what it means, expiry and site usage when known, whether a theme update is pending, and where to manage or renew it.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array() ),
		'output_schema'       => $object,
		'execute_callback'    => static function () {
			return WPZOOM_AI_Diagnostics::license_status();
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/diagnose', array(
		'label'               => 'Diagnose the site',
		'description'         => 'Runs the checks a WPZOOM support engineer does first: license, HTTPS, permalinks, static front page, homepage slideshow and its slides, menu locations, plugins the theme needs, imported demo, content volume, WP-Cron and application passwords. Each check has a status (ok, warn, info) and a concrete fix. Use it when something "does not show" or before making changes.',
		'category'            => 'wpzoom',
		'input_schema'        => $input( array() ),
		'output_schema'       => $object,
		'execute_callback'    => static function () {
			return WPZOOM_AI_Diagnostics::diagnose();
		},
		'permission_callback' => $can( 'edit_theme_options' ),
		'meta'                => $meta( true, true ),
	) );
}
add_action( 'wp_abilities_api_init', 'wpzoom_ai_connect_register_more_abilities', 20 );
