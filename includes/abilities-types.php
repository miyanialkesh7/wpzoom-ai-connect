<?php
/**
 * Abilities for content types the AI creates: custom post types with fields, and small CRMs with a form
 * (WPZOOM_AI_Custom_Types).
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpzoom_ai_connect_register_type_abilities() {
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
	$field = array(
		'type'                 => 'object',
		'properties'           => array(
			'key'      => array( 'type' => 'string', 'description' => 'Lowercase letters, digits and underscores, e.g. "price" (made from the label when left out)' ),
			'label'    => array( 'type' => 'string', 'description' => 'What the owner sees, e.g. "Price"' ),
			'type'     => array( 'type' => 'string', 'enum' => WPZOOM_AI_Custom_Types::FIELD_TYPES ),
			'choices'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'For select fields: the options' ),
			'required' => array( 'type' => 'boolean', 'description' => 'Required on the front-end form' ),
			'column'   => array( 'type' => 'boolean', 'description' => 'Show as a column in the admin list' ),
			'help'     => array( 'type' => 'string', 'description' => 'One line of help under the field' ),
		),
		'required'             => array( 'label' ),
		'additionalProperties' => false,
	);

	wp_register_ability( 'wpzoom/list-custom-types', array(
		'label'               => __( 'List the content types made by AI Connect', 'wpzoom-ai-connect' ),
		'description'         => __( 'The content types and small CRMs the AI created on this site with wpzoom/save-custom-type: fields, statuses, entry counts, admin and form details. Read it before changing a type or adding entries.', 'wpzoom-ai-connect' ),
		'category'            => 'wpzoom',
		'input_schema'        => array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false ),
		'output_schema'       => $object,
		'execute_callback'    => static function () {
			return array( 'types' => array_values( array_map( array( 'WPZOOM_AI_Custom_Types', 'describe' ), WPZOOM_AI_Custom_Types::all() ) ) );
		},
		'permission_callback' => $can( 'edit_posts' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/save-custom-type', array(
		'label'               => __( 'Create or change a content type', 'wpzoom-ai-connect' ),
		'description'         => __( 'Adds a content type to the site with its own admin menu, fields, list columns and REST route: kind "content" for things shown on the site (Properties, Events, Courses, Team; public archive and single pages) or kind "crm" for private records with statuses, a front-end form, email notifications and a dashboard widget (Leads, Bookings, Quote requests, Applications). Saving an existing slug changes it; entries keep their values. It is a description WordPress builds the type from, not code. Confirm the plan (name, fields, statuses, who gets the form emails) with the user first. After a crm type is created, put its form on a page with the shortcode it returns.', 'wpzoom-ai-connect' ),
		'category'            => 'wpzoom',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'slug'        => array( 'type' => 'string', 'description' => 'Up to 20 lowercase letters, digits or underscores, e.g. "property" or "lead"' ),
				'kind'        => array( 'type' => 'string', 'enum' => array( 'content', 'crm' ) ),
				'singular'    => array( 'type' => 'string', 'description' => 'e.g. "Property", "Lead"' ),
				'plural'      => array( 'type' => 'string', 'description' => 'e.g. "Properties", "Leads"' ),
				'description' => array( 'type' => 'string' ),
				'public'      => array( 'type' => 'boolean', 'description' => 'content kind: shown on the site with its own pages (default true). crm types are always private' ),
				'icon'        => array( 'type' => 'string', 'description' => 'A Dashicons class, e.g. "dashicons-building", "dashicons-calendar-alt", "dashicons-id"' ),
				'supports'    => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => WPZOOM_AI_Custom_Types::SUPPORTS ), 'description' => 'Built-in parts: title (always), editor, thumbnail, excerpt' ),
				'fields'      => array( 'type' => 'array', 'items' => $field, 'description' => 'Up to 30 fields. Types: text, textarea, number, date, email, url, phone, select (with choices), checkbox, image (Media Library id)' ),
				'statuses'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'crm kind: the pipeline, first one is given to new entries (default New, Contacted, Won, Lost)' ),
				'form'        => array(
					'type'                 => 'object',
					'description'          => 'The front-end form (crm kind always has one; content kind only with enabled true, entries then arrive as pending for review)',
					'properties'           => array(
						'enabled' => array( 'type' => 'boolean' ),
						'fields'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Field keys on the form, in order (default all but images and status)' ),
						'notify'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Emails told about each submission (default the site admin email; empty list for none)' ),
						'button'  => array( 'type' => 'string' ),
						'success' => array( 'type' => 'string', 'description' => 'Message shown after sending' ),
					),
					'additionalProperties' => false,
				),
			),
			'required'             => array( 'slug', 'singular', 'plural' ),
			'additionalProperties' => false,
		),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Custom_Types::save( (array) $in );
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( false, true ),
	) );

	wp_register_ability( 'wpzoom/delete-custom-type', array(
		'label'               => __( 'Remove a content type', 'wpzoom-ai-connect' ),
		'description'         => __( 'Removes a content type made with wpzoom/save-custom-type: its admin menu and form go away. Its entries stay in the database and come back if the same type is saved again (the answer includes the definition for that). Confirm with the user first.', 'wpzoom-ai-connect' ),
		'category'            => 'wpzoom',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array( 'slug' => array( 'type' => 'string' ) ),
			'required'             => array( 'slug' ),
			'additionalProperties' => false,
		),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Custom_Types::delete( sanitize_key( (string) ( $in['slug'] ?? '' ) ) );
		},
		'permission_callback' => $can( 'manage_options' ),
		'meta'                => $meta( false, true, true ),
	) );

	wp_register_ability( 'wpzoom/list-entries', array(
		'label'               => __( 'List entries of a content type', 'wpzoom-ai-connect' ),
		'description'         => __( 'Entries of a type made by AI Connect, newest first, with every field: properties, events, or leads and their status. Filter by status (crm), search words or a start date ("since", e.g. "7 days ago" or 2026-12-01).', 'wpzoom-ai-connect' ),
		'category'            => 'wpzoom',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'type'   => array( 'type' => 'string', 'description' => 'The type slug' ),
				'status' => array( 'type' => 'string', 'description' => 'crm kind: only entries with this status' ),
				'search' => array( 'type' => 'string' ),
				'since'  => array( 'type' => 'string' ),
				'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
				'page'   => array( 'type' => 'integer', 'minimum' => 1 ),
			),
			'required'             => array( 'type' ),
			'additionalProperties' => false,
		),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Custom_Types::list_entries( (array) $in );
		},
		'permission_callback' => $can( 'edit_posts' ),
		'meta'                => $meta( true, true ),
	) );

	wp_register_ability( 'wpzoom/save-entry', array(
		'label'               => __( 'Add or change an entry', 'wpzoom-ai-connect' ),
		'description'         => __( 'Adds an entry to a type made by AI Connect, or changes one by id: field values by key, title, content (types with the editor), and post_status. For a crm type, set fields.status to move it along the pipeline (e.g. "Contacted"). New entries of public types start as drafts unless post_status is "publish".', 'wpzoom-ai-connect' ),
		'category'            => 'wpzoom',
		'input_schema'        => array(
			'type'                 => 'object',
			'properties'           => array(
				'type'        => array( 'type' => 'string', 'description' => 'The type slug' ),
				'id'          => array( 'type' => 'integer', 'description' => 'An existing entry to change; leave out to add one' ),
				'title'       => array( 'type' => 'string' ),
				'content'     => array( 'type' => 'string', 'description' => 'Block markup or text, for types with the editor' ),
				'fields'      => array( 'type' => 'object', 'additionalProperties' => true, 'description' => 'Field key => value' ),
				'post_status' => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'private' ) ),
			),
			'required'             => array( 'type' ),
			'additionalProperties' => false,
		),
		'output_schema'       => $object,
		'execute_callback'    => static function ( $in ) {
			return WPZOOM_AI_Custom_Types::save_entry( (array) $in );
		},
		'permission_callback' => $can( 'edit_posts' ),
		'meta'                => $meta( false, false ),
	) );
}
add_action( 'wp_abilities_api_init', 'wpzoom_ai_connect_register_type_abilities' );
