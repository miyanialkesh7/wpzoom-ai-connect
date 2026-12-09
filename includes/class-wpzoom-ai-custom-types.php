<?php
/**
 * Content types the AI creates for the site owner: a post type with its own fields (Properties, Events, Courses) or a
 * small CRM (Leads) with statuses and a dashboard widget. A CRM is fed by a WPZOOM Forms form: each submission
 * WPZOOM Forms saves (it keeps doing the form, the spam checks and the email) also becomes an entry here.
 *
 * Each type is a description saved in the option wpzoom_ai_connect_custom_types (labels, fields, statuses, form
 * settings), the way post type plugins keep theirs. This file builds the post type, its meta fields, the edit screen,
 * list columns, the status filter and the dashboard widget from those descriptions. Nothing the AI sends is
 * run as code. Removing a type keeps its entries in the database; saving the type again brings them back.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Custom_Types {

	const OPTION     = 'wpzoom_ai_connect_custom_types';
	const FLUSH      = 'wpzoom_ai_connect_custom_types_flush';
	const META       = '_wpzai_';
	const SOURCE     = '_wpzai_source';
	const SUBMISSION = '_wpzai_submission';
	const OTHER      = '_wpzai_other';
	const FORM_TYPE  = 'wpzf-form';

	const FIELD_TYPES = array( 'text', 'textarea', 'number', 'date', 'email', 'url', 'phone', 'select', 'checkbox', 'image' );
	const SUPPORTS    = array( 'title', 'editor', 'thumbnail', 'excerpt' );
	const MAX_TYPES   = 20;
	const MAX_FIELDS  = 30;

	/** Names WordPress or common plugins already use for post types or query vars. */
	const RESERVED = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'action', 'author', 'order', 'theme', 'type', 'name', 'status', 'term', 'taxonomy', 'search', 'year', 'month', 'day', 'page_id', 'p', 'cat', 'tag', 'product', 'shop_order', 'feed', 'embed' );

	const DEFAULT_STATUSES = array( 'New', 'Contacted', 'Won', 'Lost' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'status_filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_by_status' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'save_post_wpzf-submission', array( __CLASS__, 'from_submission' ), 20, 3 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'privacy_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'privacy_erasers' ) );
	}

	/* ----- the saved descriptions ----- */

	/** Every saved type, by slug. */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	public static function get( string $slug ): ?array {
		$all = self::all();
		return isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/** Whether a post type was made here. */
	public static function is_ours( string $post_type ): bool {
		return null !== self::get( $post_type );
	}

	private static function meta_key( string $field ): string {
		return self::META . $field;
	}

	/* ----- registration ----- */

	public static function register() {
		self::register_types();
		if ( get_option( self::FLUSH ) ) {
			delete_option( self::FLUSH );
			flush_rewrite_rules( false );
		}
	}

	/** Registers every saved type that is not registered yet (also right after one is saved, for the same request). */
	private static function register_types() {
		foreach ( self::all() as $slug => $type ) {
			if ( ! is_array( $type ) || post_type_exists( $slug ) ) {
				continue;
			}
			$crm    = 'crm' === ( $type['kind'] ?? '' );
			$public = ! empty( $type['public'] );
			register_post_type(
				$slug,
				array(
					'labels'              => array(
						'name'               => $type['plural'],
						'singular_name'      => $type['singular'],
						'menu_name'          => $type['plural'],
						/* translators: %s: the type's singular name, e.g. "Property" */
						'add_new_item'       => sprintf( __( 'Add %s', 'wpzoom-ai-connect' ), $type['singular'] ),
						/* translators: %s: the type's singular name */
						'edit_item'          => sprintf( __( 'Edit %s', 'wpzoom-ai-connect' ), $type['singular'] ),
						/* translators: %s: the type's plural name */
						'all_items'          => sprintf( __( 'All %s', 'wpzoom-ai-connect' ), $type['plural'] ),
						/* translators: %s: the type's plural name */
						'search_items'       => sprintf( __( 'Search %s', 'wpzoom-ai-connect' ), $type['plural'] ),
						/* translators: %s: the type's plural name */
						'not_found'          => sprintf( __( 'No %s yet.', 'wpzoom-ai-connect' ), strtolower( $type['plural'] ) ),
					),
					'description'         => $type['description'] ?? '',
					'public'              => $public,
					'publicly_queryable'  => $public,
					'exclude_from_search' => ! $public,
					'show_ui'             => true,
					'show_in_menu'        => true,
					'show_in_nav_menus'   => $public,
					'show_in_rest'        => true,
					'rest_base'           => $slug,
					'has_archive'         => $public,
					'rewrite'             => $public ? array( 'slug' => $type['rewrite'] ?? str_replace( '_', '-', $slug ) ) : false,
					'menu_icon'           => $type['icon'] ?? ( $crm ? 'dashicons-id' : 'dashicons-admin-post' ),
					'menu_position'       => 26,
					// custom-fields: so the REST API returns the fields under "meta" too.
					'supports'            => array_merge( array_values( array_intersect( (array) ( $type['supports'] ?? array( 'title' ) ), self::SUPPORTS ) ), $crm ? array( 'custom-fields' ) : array( 'custom-fields', 'page-attributes' ) ),
					'capability_type'     => 'post',
					'map_meta_cap'        => true,
				)
			);
			foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
				register_post_meta(
					$slug,
					self::meta_key( $field['key'] ),
					array(
						'type'              => in_array( $field['type'], array( 'number', 'image' ), true ) ? 'number' : ( 'checkbox' === $field['type'] ? 'boolean' : 'string' ),
						'single'            => true,
						'show_in_rest'      => true,
						'description'       => $field['label'],
						// The field as it is defined now: the type may have changed since this was registered.
						'sanitize_callback' => static function ( $value ) use ( $slug, $field ) {
							$now = $field;
							foreach ( (array) ( self::get( $slug )['fields'] ?? array() ) as $f ) {
								if ( $f['key'] === $field['key'] ) {
									$now = $f;
								}
							}
							$clean = self::clean_value( $now, $value );
							return is_wp_error( $clean ) ? '' : $clean;
						},
						'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
							return current_user_can( 'edit_post', $post_id );
						},
					)
				);
			}
			if ( ! empty( $type['fields'] ) ) {
				add_filter( "manage_{$slug}_posts_columns", array( __CLASS__, 'columns' ) );
				add_action( "manage_{$slug}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
			}
		}
	}

	/* ----- saving a type ----- */

	/**
	 * Creates or replaces a type from the AI's description. Entries already saved keep their values; a removed
	 * field's values stay in the database and come back if the field is added again.
	 *
	 * @return array|WP_Error
	 */
	public static function save( array $in ) {
		$slug = sanitize_key( (string) ( $in['slug'] ?? '' ) );
		if ( '' === $slug || strlen( $slug ) > 20 || ! preg_match( '/^[a-z][a-z0-9_]*$/', $slug ) ) {
			return new WP_Error( 'bad_slug', __( 'slug must be 1 to 20 lowercase letters, digits or underscores, starting with a letter, e.g. "property" or "lead".', 'wpzoom-ai-connect' ) );
		}
		if ( in_array( $slug, self::RESERVED, true ) ) {
			return new WP_Error( 'reserved_slug', __( 'That slug is used by WordPress or a common plugin. Pick another, e.g. "properties" or "leads".', 'wpzoom-ai-connect' ) );
		}
		$all      = self::all();
		$existing = $all[ $slug ] ?? null;
		if ( ! $existing && post_type_exists( $slug ) ) {
			return new WP_Error( 'slug_taken', __( 'Another plugin or the theme already registers a post type with this slug. Pick another slug.', 'wpzoom-ai-connect' ) );
		}
		if ( ! $existing && count( $all ) >= self::MAX_TYPES ) {
			return new WP_Error( 'too_many', __( 'This site already has the most content types AI Connect makes (20). Remove one first.', 'wpzoom-ai-connect' ) );
		}

		$kind     = 'crm' === ( $in['kind'] ?? $existing['kind'] ?? 'content' ) ? 'crm' : 'content';
		$crm      = 'crm' === $kind;
		$singular = self::label( $in['singular'] ?? $existing['singular'] ?? '', 40 );
		$plural   = self::label( $in['plural'] ?? $existing['plural'] ?? '', 40 );
		if ( '' === $singular || '' === $plural ) {
			return new WP_Error( 'labels', __( 'singular and plural names are required, e.g. "Property" and "Properties".', 'wpzoom-ai-connect' ) );
		}

		$fields = self::clean_fields( (array) ( $in['fields'] ?? $existing['fields'] ?? array() ) );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( $crm ) {
			$statuses = array_values( array_filter( array_map( static function ( $s ) {
				return self::label( $s, 40 );
			}, (array) ( $in['statuses'] ?? self::status_choices( $existing ) ?: self::DEFAULT_STATUSES ) ) ) );
			$statuses = array_slice( array_unique( $statuses ), 0, 12 );
			if ( ! $statuses ) {
				$statuses = self::DEFAULT_STATUSES;
			}
			$fields = array_values( array_filter( $fields, static function ( $f ) {
				return 'status' !== $f['key'];
			} ) );
			$fields[] = array(
				'key'      => 'status',
				'label'    => __( 'Status', 'wpzoom-ai-connect' ),
				'type'     => 'select',
				'choices'  => $statuses,
				'required' => false,
				'column'   => true,
				'help'     => '',
			);
		}

		$supports = array_values( array_intersect( (array) ( $in['supports'] ?? $existing['supports'] ?? ( $crm ? array( 'title' ) : array( 'title', 'editor', 'thumbnail' ) ) ), self::SUPPORTS ) );
		if ( ! in_array( 'title', $supports, true ) ) {
			array_unshift( $supports, 'title' );
		}
		$icon = sanitize_html_class( (string) ( $in['icon'] ?? $existing['icon'] ?? '' ) );
		if ( 0 !== strpos( $icon, 'dashicons-' ) ) {
			$icon = $crm ? 'dashicons-id' : 'dashicons-admin-post';
		}

		$type = array(
			'slug'        => $slug,
			'kind'        => $kind,
			'singular'    => $singular,
			'plural'      => $plural,
			'description' => self::label( $in['description'] ?? $existing['description'] ?? '', 200 ),
			'public'      => $crm ? false : (bool) ( $in['public'] ?? $existing['public'] ?? true ),
			'icon'        => $icon,
			'supports'    => $supports,
			'fields'      => $fields,
			'created'     => $existing['created'] ?? gmdate( 'c' ),
			'updated'     => gmdate( 'c' ),
		);

		$form_id = array_key_exists( 'form_id', $in ) ? absint( $in['form_id'] ) : absint( $existing['form_id'] ?? 0 );
		if ( $form_id ) {
			if ( self::FORM_TYPE !== get_post_type( $form_id ) ) {
				return new WP_Error( 'form', __( 'No WPZOOM Forms form has this id. Make one with wpzoom/create-form (WPZOOM Forms, free on WordPress.org) and pass its form_id.', 'wpzoom-ai-connect' ) );
			}
			foreach ( $all as $other_slug => $other ) {
				if ( $other_slug !== $slug && (int) ( $other['form_id'] ?? 0 ) === $form_id ) {
					/* translators: %s: another type's plural name */
					return new WP_Error( 'form_taken', sprintf( __( 'That form already feeds %s. Each form feeds one type.', 'wpzoom-ai-connect' ), $other['plural'] ) );
				}
			}
			$type['form_id'] = $form_id;
		}

		$all[ $slug ] = $type;
		update_option( self::OPTION, $all, true );
		update_option( self::FLUSH, 1, true );
		self::register_types();

		return array(
			'saved'     => $existing ? 'updated' : 'created',
			'type'      => self::describe( $type ),
			'admin_url' => admin_url( 'edit.php?post_type=' . $slug ),
			'note'      => $existing
				? __( 'Updated. Entries keep their values; a field you removed keeps its values in the database and comes back if you add it again.', 'wpzoom-ai-connect' )
				: __( 'Created. It shows in the WordPress admin menu now. Add entries with wpzoom/save-entry.', 'wpzoom-ai-connect' ),
		);
	}

	/** @return array|WP_Error */
	public static function delete( string $slug ) {
		$all = self::all();
		if ( ! isset( $all[ $slug ] ) ) {
			return new WP_Error( 'not_found', __( 'No content type made by AI Connect has this slug. wpzoom/list-custom-types lists them.', 'wpzoom-ai-connect' ) );
		}
		$count = array_sum( (array) wp_count_posts( $slug ) );
		$old   = $all[ $slug ];
		unset( $all[ $slug ] );
		update_option( self::OPTION, $all, true );
		update_option( self::FLUSH, 1, true );
		return array(
			'removed'        => $slug,
			'entries_kept'   => (int) $count,
			'definition'     => $old,
			'note'           => __( 'The type is gone from the admin menu and its linked form no longer adds entries. Its entries are kept in the database: saving the same type again (the definition above) brings them back.', 'wpzoom-ai-connect' ),
		);
	}

	/** What list-custom-types reports for a type. */
	public static function describe( array $type ): array {
		$slug   = $type['slug'];
		$counts = post_type_exists( $slug ) ? (array) wp_count_posts( $slug ) : array();
		$out    = array(
			'slug'        => $slug,
			'kind'        => $type['kind'],
			'singular'    => $type['singular'],
			'plural'      => $type['plural'],
			'public'      => ! empty( $type['public'] ),
			'fields'      => array_map( static function ( $f ) {
				return array_filter( array(
					'key'      => $f['key'],
					'label'    => $f['label'],
					'type'     => $f['type'],
					'choices'  => $f['choices'] ?? null,
					'required' => ! empty( $f['required'] ) ?: null,
				), static function ( $v ) {
					return null !== $v;
				} );
			}, (array) $type['fields'] ),
			'entries'     => (int) array_sum( array_map( 'intval', $counts ) ),
			'admin_url'   => admin_url( 'edit.php?post_type=' . $slug ),
			'rest_route'  => '/wp/v2/' . $slug,
		);
		if ( ! empty( $type['public'] ) && post_type_exists( $slug ) ) {
			$out['archive_url'] = get_post_type_archive_link( $slug );
		}
		if ( 'crm' !== $type['kind'] ) {
			$out['show_on_a_page'] = array(
				'block'     => '<!-- wp:wpzoom-ai-connect/entries {"type":"' . $slug . '","layout":"cards","columns":3} /-->',
				'shortcode' => '[wpzoom_ai_entries type="' . $slug . '" layout="cards" columns="3"]',
				'layouts'   => 'cards (image, title, text, chosen fields), list, faq (title as the question, content as the answer, with FAQ markup for search engines), quotes (content as the quote, a "rating" field as stars, a "role" field under the name), table (title and chosen fields)',
				'options'   => 'fields: field keys to show; limit; orderby: manual (the entry "order", then oldest first), newest or title; where: "field_key:value"',
			);
		}
		$form_id = (int) ( $type['form_id'] ?? 0 );
		if ( $form_id ) {
			$form        = get_post( $form_id );
			$out['form'] = array(
				'form_id'  => $form_id,
				'title'    => $form ? get_the_title( $form ) : null,
				'edit_url' => $form ? admin_url( 'post.php?post=' . $form_id . '&action=edit' ) : null,
				'note'     => post_type_exists( self::FORM_TYPE ) && $form
					? __( 'Each submission of this WPZOOM Forms form also becomes an entry here (WPZOOM Forms still stores it and sends its email). Answers are matched to fields by label; the rest are kept as other answers.', 'wpzoom-ai-connect' )
					: __( 'The linked WPZOOM Forms form is missing, or WPZOOM Forms is not active: no new entries arrive until it is back.', 'wpzoom-ai-connect' ),
			);
		} elseif ( 'crm' === $type['kind'] ) {
			$out['form'] = array( 'note' => __( 'No form linked yet. Make one with wpzoom/create-form (WPZOOM Forms) using fields with the same labels, then save this type again with its form_id.', 'wpzoom-ai-connect' ) );
		}
		if ( 'crm' === $type['kind'] ) {
			$out['statuses'] = self::status_choices( $type );
		}
		return $out;
	}

	/* ----- cleaning input ----- */

	private static function label( $value, int $max ): string {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	private static function status_choices( ?array $type ): array {
		foreach ( (array) ( $type['fields'] ?? array() ) as $f ) {
			if ( 'status' === $f['key'] ) {
				return (array) ( $f['choices'] ?? array() );
			}
		}
		return array();
	}

	/** @return array|WP_Error */
	private static function clean_fields( array $fields ) {
		$out  = array();
		$seen = array();
		foreach ( array_slice( $fields, 0, self::MAX_FIELDS ) as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$label = self::label( $f['label'] ?? '', 60 );
			$key   = sanitize_key( (string) ( $f['key'] ?? '' ) );
			if ( '' === $key ) {
				$key = sanitize_key( str_replace( array( ' ', '-' ), '_', strtolower( $label ) ) );
			}
			$key  = substr( $key, 0, 32 );
			$type = in_array( $f['type'] ?? 'text', self::FIELD_TYPES, true ) ? $f['type'] : 'text';
			if ( '' === $key || '' === $label ) {
				return new WP_Error( 'field', __( 'Every field needs a label (and optionally a key of lowercase letters, digits and underscores).', 'wpzoom-ai-connect' ) );
			}
			if ( isset( $seen[ $key ] ) ) {
				/* translators: %s: field key */
				return new WP_Error( 'field_twice', sprintf( __( 'Two fields have the key "%s".', 'wpzoom-ai-connect' ), $key ) );
			}
			$seen[ $key ] = true;
			$field        = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'required' => ! empty( $f['required'] ),
				'column'   => ! empty( $f['column'] ),
				'help'     => self::label( $f['help'] ?? '', 140 ),
			);
			if ( 'select' === $type ) {
				$choices = array_values( array_unique( array_filter( array_map( static function ( $c ) {
					return self::label( $c, 60 );
				}, (array) ( $f['choices'] ?? array() ) ) ) ) );
				if ( ! $choices ) {
					/* translators: %s: field label */
					return new WP_Error( 'choices', sprintf( __( 'The select field "%s" needs a list of choices.', 'wpzoom-ai-connect' ), $label ) );
				}
				$field['choices'] = array_slice( $choices, 0, 30 );
			}
			$out[] = $field;
		}
		return $out;
	}

	/**
	 * A field value as it is stored, or an error naming the field.
	 *
	 * @return mixed|WP_Error
	 */
	public static function clean_value( array $field, $value ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		switch ( $field['type'] ) {
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'number':
				return is_numeric( $value ) ? $value + 0 : new WP_Error( 'value', sprintf( '%s: a number', $field['label'] ) );
			case 'date':
				$d = date_create_immutable( (string) $value );
				return $d ? $d->format( 'Y-m-d' ) : new WP_Error( 'value', sprintf( '%s: a date like 2026-12-31', $field['label'] ) );
			case 'email':
				$e = sanitize_email( (string) $value );
				return is_email( $e ) ? $e : new WP_Error( 'value', sprintf( '%s: an email address', $field['label'] ) );
			case 'url':
				$u = esc_url_raw( (string) $value, array( 'http', 'https' ) );
				return '' !== $u ? $u : new WP_Error( 'value', sprintf( '%s: a web address starting with https://', $field['label'] ) );
			case 'phone':
				return substr( preg_replace( '/[^0-9+()\-.\s]/', '', (string) $value ), 0, 40 );
			case 'select':
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
					if ( 0 === strcasecmp( $choice, trim( (string) $value ) ) ) {
						return $choice;
					}
				}
				return new WP_Error( 'value', sprintf( '%s: one of %s', $field['label'], implode( ', ', (array) $field['choices'] ) ) );
			case 'checkbox':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			case 'image':
				$id = absint( $value );
				return $id && wp_attachment_is_image( $id ) ? $id : new WP_Error( 'value', sprintf( '%s: the id of an image in the Media Library', $field['label'] ) );
			default:
				return substr( sanitize_text_field( (string) $value ), 0, 500 );
		}
	}

	/* ----- entries ----- */

	/** @return array|WP_Error */
	public static function list_entries( array $in ) {
		$slug = sanitize_key( (string) ( $in['type'] ?? '' ) );
		$type = self::get( $slug );
		if ( ! $type ) {
			return new WP_Error( 'not_found', __( 'No content type made by AI Connect has this slug. wpzoom/list-custom-types lists them.', 'wpzoom-ai-connect' ) );
		}
		$args = array(
			'post_type'      => $slug,
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => min( 50, max( 1, (int) ( $in['limit'] ?? 20 ) ) ),
			'paged'          => max( 1, (int) ( $in['page'] ?? 1 ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			's'              => isset( $in['search'] ) ? sanitize_text_field( (string) $in['search'] ) : '',
		);
		if ( ! empty( $in['status'] ) ) {
			$args['meta_query'] = array( array( 'key' => self::meta_key( 'status' ), 'value' => sanitize_text_field( (string) $in['status'] ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( ! empty( $in['since'] ) && strtotime( (string) $in['since'] ) ) {
			$args['date_query'] = array( array( 'after' => gmdate( 'Y-m-d H:i:s', strtotime( (string) $in['since'] ) ), 'inclusive' => true ) );
		}
		$query   = new WP_Query( $args );
		$entries = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$entries[] = self::entry( $type, $post );
		}
		return array(
			'type'    => $slug,
			'total'   => (int) $query->found_posts,
			'page'    => (int) $args['paged'],
			'entries' => $entries,
		);
	}

	private static function entry( array $type, WP_Post $post ): array {
		$values = array();
		foreach ( (array) $type['fields'] as $f ) {
			$v = get_post_meta( $post->ID, self::meta_key( $f['key'] ), true );
			if ( '' !== $v && null !== $v ) {
				$values[ $f['key'] ] = 'image' === $f['type'] ? array( 'id' => (int) $v, 'url' => wp_get_attachment_image_url( (int) $v, 'medium' ) ) : $v;
			}
		}
		$out = array(
			'id'        => $post->ID,
			'title'     => get_the_title( $post ),
			'date'      => get_post_time( 'c', true, $post ) ?: get_post_time( 'c', false, $post ),
			'status'    => $post->post_status,
			'fields'    => $values,
			'edit_link' => get_edit_post_link( $post->ID, 'raw' ),
		);
		if ( 'crm' !== $type['kind'] ) {
			$out['order'] = (int) $post->menu_order;
			$image        = get_post_thumbnail_id( $post );
			if ( $image ) {
				$out['featured_media'] = (int) $image;
			}
		}
		if ( ! empty( $type['public'] ) && 'publish' === $post->post_status ) {
			$out['link'] = get_permalink( $post );
		}
		$source = get_post_meta( $post->ID, self::SOURCE, true );
		if ( $source ) {
			$out['submitted_from'] = $source;
		}
		$other = get_post_meta( $post->ID, self::OTHER, true );
		if ( $other ) {
			$out['other_answers'] = $other;
		}
		if ( in_array( 'editor', (array) $type['supports'], true ) && '' !== $post->post_content ) {
			$out['content'] = wp_trim_words( wp_strip_all_tags( $post->post_content ), 60 );
		}
		return $out;
	}

	/** @return array|WP_Error */
	public static function save_entry( array $in ) {
		$slug = sanitize_key( (string) ( $in['type'] ?? '' ) );
		$type = self::get( $slug );
		if ( ! $type || ! post_type_exists( $slug ) ) {
			return new WP_Error( 'not_found', __( 'No content type made by AI Connect has this slug. wpzoom/list-custom-types lists them.', 'wpzoom-ai-connect' ) );
		}
		if ( ! WPZOOM_AI_Post_Types::may_write( $slug ) ) {
			return new WP_Error( 'closed', __( 'The site owner set this type to read only for the AI on the AI Connect screen.', 'wpzoom-ai-connect' ) );
		}
		$id = absint( $in['id'] ?? 0 );
		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_type !== $slug ) {
				return new WP_Error( 'no_entry', __( 'No entry of this type has that id.', 'wpzoom-ai-connect' ) );
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return new WP_Error( 'cannot', __( 'The connected user cannot edit this entry.', 'wpzoom-ai-connect' ) );
			}
		} elseif ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'cannot', __( 'The connected user cannot add entries.', 'wpzoom-ai-connect' ) );
		}

		$fields  = array();
		$errors  = array();
		$byKey   = array();
		foreach ( (array) $type['fields'] as $f ) {
			$byKey[ $f['key'] ] = $f;
		}
		foreach ( (array) ( $in['fields'] ?? array() ) as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( ! isset( $byKey[ $key ] ) ) {
				/* translators: 1: field key, 2: list of keys */
				$errors[] = sprintf( __( 'Unknown field "%1$s"; this type has %2$s.', 'wpzoom-ai-connect' ), $key, implode( ', ', array_keys( $byKey ) ) );
				continue;
			}
			$clean = self::clean_value( $byKey[ $key ], $value );
			if ( is_wp_error( $clean ) ) {
				$errors[] = $clean->get_error_message();
				continue;
			}
			$fields[ $key ] = $clean;
		}
		if ( $errors ) {
			return new WP_Error( 'fields', implode( ' ', $errors ) );
		}

		$postarr = array( 'post_type' => $slug );
		if ( isset( $in['title'] ) ) {
			$postarr['post_title'] = sanitize_text_field( (string) $in['title'] );
		}
		if ( isset( $in['content'] ) && in_array( 'editor', (array) $type['supports'], true ) ) {
			$postarr['post_content'] = wp_kses_post( (string) $in['content'] );
		}
		$status = $in['post_status'] ?? null;
		if ( $status && in_array( $status, array( 'publish', 'draft', 'private' ), true ) ) {
			$postarr['post_status'] = $status;
		}
		if ( isset( $in['excerpt'] ) && in_array( 'excerpt', (array) $type['supports'], true ) ) {
			$postarr['post_excerpt'] = sanitize_textarea_field( (string) $in['excerpt'] );
		}
		if ( isset( $in['order'] ) ) {
			$postarr['menu_order'] = (int) $in['order'];
		}
		$image = absint( $in['featured_media'] ?? 0 );
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			return new WP_Error( 'image', __( 'featured_media must be the id of an image in the Media Library.', 'wpzoom-ai-connect' ) );
		}
		if ( $id ) {
			$postarr['ID'] = $id;
			$result        = wp_update_post( wp_slash( $postarr ), true );
		} else {
			if ( empty( $postarr['post_title'] ) ) {
				$postarr['post_title'] = self::title_from( $type, $fields );
			}
			$postarr['post_status'] = $postarr['post_status'] ?? ( empty( $type['public'] ) ? 'publish' : 'draft' );
			if ( 'crm' === $type['kind'] && ! isset( $fields['status'] ) ) {
				$fields['status'] = self::status_choices( $type )[0] ?? '';
			}
			$result = wp_insert_post( wp_slash( $postarr ), true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( $fields as $key => $value ) {
			update_post_meta( (int) $result, self::meta_key( $key ), $value );
		}
		if ( $image ) {
			set_post_thumbnail( (int) $result, $image );
		}
		$post = get_post( (int) $result );
		return array( 'saved' => $id ? 'updated' : 'created', 'entry' => self::entry( $type, $post ) );
	}

	private static function title_from( array $type, array $values ): string {
		foreach ( array( 'name', 'full_name', 'title', 'company', 'email' ) as $key ) {
			if ( ! empty( $values[ $key ] ) && is_string( $values[ $key ] ) ) {
				return $values[ $key ];
			}
		}
		foreach ( (array) $type['fields'] as $f ) {
			if ( in_array( $f['type'], array( 'text', 'email' ), true ) && ! empty( $values[ $f['key'] ] ) ) {
				return (string) $values[ $f['key'] ];
			}
		}
		/* translators: 1: type's singular name, 2: date */
		return sprintf( __( '%1$s %2$s', 'wpzoom-ai-connect' ), $type['singular'], wp_date( get_option( 'date_format' ) . ' H:i' ) );
	}

	/* ----- edit screen ----- */

	public static function meta_boxes() {
		foreach ( self::all() as $slug => $type ) {
			if ( ! empty( $type['fields'] ) ) {
				add_meta_box( 'wpzai-fields', __( 'Details', 'wpzoom-ai-connect' ), array( __CLASS__, 'render_meta_box' ), $slug, 'normal', 'high' );
			}
		}
	}

	public static function render_meta_box( WP_Post $post ) {
		$type = self::get( $post->post_type );
		if ( ! $type ) {
			return;
		}
		wp_nonce_field( 'wpzai_fields_' . $post->ID, 'wpzai_fields_nonce' );
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( (array) $type['fields'] as $f ) {
			$name  = 'wpzai_fields[' . $f['key'] . ']';
			$id    = 'wpzai-' . $f['key'];
			$value = get_post_meta( $post->ID, self::meta_key( $f['key'] ), true );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
			self::render_input( $f, $name, $id, $value, false );
			if ( ! empty( $f['help'] ) ) {
				echo '<p class="description">' . esc_html( $f['help'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		$other = get_post_meta( $post->ID, self::OTHER, true );
		foreach ( is_array( $other ) ? $other : array() as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( (string) $value ) ) . '</td></tr>';
		}
		$source = get_post_meta( $post->ID, self::SOURCE, true );
		if ( $source ) {
			echo '<tr><th scope="row">' . esc_html__( 'Sent from', 'wpzoom-ai-connect' ) . '</th><td><a href="' . esc_url( $source ) . '">' . esc_html( $source ) . '</a></td></tr>';
		}
		$submission = (int) get_post_meta( $post->ID, self::SUBMISSION, true );
		if ( $submission && get_post( $submission ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Form submission', 'wpzoom-ai-connect' ) . '</th><td><a href="' . esc_url( (string) get_edit_post_link( $submission ) ) . '">' . esc_html__( 'View in WPZOOM Forms', 'wpzoom-ai-connect' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/** One field's input on the edit screen. */
	private static function render_input( array $f, string $name, string $id, $value, bool $front ) {
		$required = $front && ! empty( $f['required'] ) ? ' required' : '';
		$class    = $front ? '' : ' class="regular-text"';
		switch ( $f['type'] ) {
			case 'textarea':
				echo '<textarea name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" rows="4"' . ( $front ? '' : ' class="large-text"' ) . $required . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed attribute strings.
				break;
			case 'select':
				echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"' . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
				if ( $front || 'status' !== $f['key'] ) {
					echo '<option value="">' . esc_html__( 'Choose…', 'wpzoom-ai-connect' ) . '</option>';
				}
				foreach ( (array) $f['choices'] as $choice ) {
					echo '<option value="' . esc_attr( $choice ) . '"' . selected( (string) $value, $choice, false ) . '>' . esc_html( $choice ) . '</option>';
				}
				echo '</select>';
				break;
			case 'checkbox':
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="1"' . checked( (bool) $value, true, false ) . '> ' . esc_html( $f['label'] ) . '</label>';
				break;
			case 'image':
				echo '<input type="number" min="0" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $value ) . '" class="small-text"> ';
				echo '<span class="description">' . esc_html__( 'Media Library image id', 'wpzoom-ai-connect' ) . '</span>';
				if ( $value ) {
					echo '<p>' . wp_get_attachment_image( (int) $value, 'thumbnail' ) . '</p>';
				}
				break;
			default:
				$map  = array( 'number' => 'number', 'date' => 'date', 'email' => 'email', 'url' => 'url', 'phone' => 'tel' );
				$html = $map[ $f['type'] ] ?? 'text';
				echo '<input type="' . esc_attr( $html ) . '"' . ( 'number' === $html ? ' step="any"' : '' ) . ' name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $value ) . '"' . $class . $required . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function save_meta_box( int $post_id, WP_Post $post ) {
		$type = self::get( $post->post_type );
		if ( ! $type || ! isset( $_POST['wpzai_fields_nonce'] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpzai_fields_nonce'] ) ), 'wpzai_fields_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$posted = isset( $_POST['wpzai_fields'] ) && is_array( $_POST['wpzai_fields'] ) ? wp_unslash( $_POST['wpzai_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cleaned by clean_value below.
		foreach ( (array) $type['fields'] as $f ) {
			if ( ! array_key_exists( $f['key'], $posted ) ) {
				continue;
			}
			$clean = self::clean_value( $f, $posted[ $f['key'] ] );
			if ( ! is_wp_error( $clean ) ) {
				update_post_meta( $post_id, self::meta_key( $f['key'] ), $clean );
			}
		}
	}

	/* ----- list screen ----- */

	public static function columns( array $columns ): array {
		$type = self::get( (string) ( get_current_screen()->post_type ?? '' ) );
		if ( ! $type ) {
			return $columns;
		}
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		foreach ( (array) $type['fields'] as $f ) {
			if ( ! empty( $f['column'] ) ) {
				$columns[ 'wpzai_' . $f['key'] ] = $f['label'];
			}
		}
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	public static function column( string $column, int $post_id ) {
		if ( 0 !== strpos( $column, 'wpzai_' ) ) {
			return;
		}
		$type = self::get( (string) get_post_type( $post_id ) );
		$key  = substr( $column, 6 );
		foreach ( (array) ( $type['fields'] ?? array() ) as $f ) {
			if ( $f['key'] !== $key ) {
				continue;
			}
			$v = get_post_meta( $post_id, self::meta_key( $key ), true );
			if ( '' === $v || null === $v ) {
				echo '<span aria-hidden="true">—</span>';
			} elseif ( 'email' === $f['type'] ) {
				echo '<a href="' . esc_url( 'mailto:' . $v ) . '">' . esc_html( $v ) . '</a>';
			} elseif ( 'url' === $f['type'] ) {
				echo '<a href="' . esc_url( $v ) . '">' . esc_html( wp_parse_url( $v, PHP_URL_HOST ) ?: $v ) . '</a>';
			} elseif ( 'image' === $f['type'] ) {
				echo wp_get_attachment_image( (int) $v, array( 48, 48 ) );
			} elseif ( 'checkbox' === $f['type'] ) {
				echo $v ? esc_html__( 'Yes', 'wpzoom-ai-connect' ) : esc_html__( 'No', 'wpzoom-ai-connect' );
			} else {
				echo esc_html( wp_trim_words( (string) $v, 12 ) );
			}
		}
	}

	public static function status_filter( string $post_type ) {
		$type = self::get( $post_type );
		if ( ! $type || 'crm' !== $type['kind'] ) {
			return;
		}
		$current = isset( $_GET['wpzai_status'] ) ? sanitize_text_field( wp_unslash( $_GET['wpzai_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a list filter.
		echo '<label class="screen-reader-text" for="wpzai-status">' . esc_html__( 'Filter by status', 'wpzoom-ai-connect' ) . '</label>';
		echo '<select name="wpzai_status" id="wpzai-status"><option value="">' . esc_html__( 'All statuses', 'wpzoom-ai-connect' ) . '</option>';
		foreach ( self::status_choices( $type ) as $choice ) {
			echo '<option value="' . esc_attr( $choice ) . '"' . selected( $current, $choice, false ) . '>' . esc_html( $choice ) . '</option>';
		}
		echo '</select>';
	}

	public static function filter_by_status( WP_Query $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || empty( $_GET['wpzai_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$type = self::get( (string) $query->get( 'post_type' ) );
		if ( ! $type || 'crm' !== $type['kind'] ) {
			return;
		}
		$query->set( 'meta_query', array( array( 'key' => self::meta_key( 'status' ), 'value' => sanitize_text_field( wp_unslash( $_GET['wpzai_status'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.DB.SlowDBQuery
	}

	/* ----- dashboard ----- */

	public static function dashboard() {
		foreach ( self::all() as $slug => $type ) {
			if ( 'crm' === $type['kind'] && post_type_exists( $slug ) && current_user_can( 'edit_posts' ) ) {
				wp_add_dashboard_widget( 'wpzai_' . $slug, $type['plural'], array( __CLASS__, 'render_dashboard' ), null, $type );
			}
		}
	}

	public static function render_dashboard( $unused, array $box ) {
		$type   = $box['args'];
		$slug   = $type['slug'];
		$first  = self::status_choices( $type )[0] ?? '';
		$week   = new WP_Query( array( 'post_type' => $slug, 'post_status' => 'any', 'date_query' => array( array( 'after' => '7 days ago' ) ), 'fields' => 'ids', 'posts_per_page' => 1 ) );
		$open   = $first ? new WP_Query( array( 'post_type' => $slug, 'post_status' => 'any', 'meta_query' => array( array( 'key' => self::meta_key( 'status' ), 'value' => $first ) ), 'fields' => 'ids', 'posts_per_page' => 1 ) ) : null; // phpcs:ignore WordPress.DB.SlowDBQuery
		$latest = get_posts( array( 'post_type' => $slug, 'post_status' => 'any', 'numberposts' => 5 ) );
		echo '<p>';
		/* translators: 1: number, 2: plural name */
		echo esc_html( sprintf( _n( '%1$s new in the last 7 days', '%1$s new in the last 7 days', (int) $week->found_posts, 'wpzoom-ai-connect' ), number_format_i18n( (int) $week->found_posts ) ) );
		if ( $open ) {
			$url = admin_url( 'edit.php?post_type=' . $slug . '&wpzai_status=' . rawurlencode( $first ) );
			/* translators: 1: number, 2: status name */
			echo ' · <a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( '%1$s marked %2$s', 'wpzoom-ai-connect' ), number_format_i18n( (int) $open->found_posts ), $first ) ) . '</a>';
		}
		echo '</p>';
		if ( $latest ) {
			echo '<ul>';
			foreach ( $latest as $post ) {
				$status = get_post_meta( $post->ID, self::meta_key( 'status' ), true );
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a> <span class="description">' . esc_html( trim( $status . ' · ' . human_time_diff( get_post_time( 'U', true, $post ) ) . ' ' . __( 'ago', 'wpzoom-ai-connect' ), ' ·' ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=' . $slug ) ) . '">' . esc_html( sprintf( /* translators: %s: plural name */ __( 'All %s', 'wpzoom-ai-connect' ), $type['plural'] ) ) . '</a></p>';
	}

	/* ----- WPZOOM Forms submissions become entries ----- */

	/** A label made comparable: "E-mail address" and "email_address" match. */
	private static function normalize( string $label ): string {
		return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $label ) ) );
	}

	/**
	 * Copies a new WPZOOM Forms submission into the type its form feeds. WPZOOM Forms saves the answers keyed by field
	 * label in _wpzf_fields (meta_input, so they are there before save_post runs); spam is saved with status "spam"
	 * and skipped. Answers go to the fields with the same label or key, the first email address to the first email
	 * field, and the rest are kept as other answers.
	 */
	public static function from_submission( int $post_id, WP_Post $post, bool $update ) {
		if ( $update || 'publish' !== $post->post_status ) {
			return;
		}
		$form_id = (int) get_post_meta( $post_id, '_wpzf_form_id', true );
		$type    = null;
		foreach ( self::all() as $candidate ) {
			if ( $form_id && (int) ( $candidate['form_id'] ?? 0 ) === $form_id && post_type_exists( $candidate['slug'] ) ) {
				$type = $candidate;
				break;
			}
		}
		if ( ! $type ) {
			return;
		}
		$answers = get_post_meta( $post_id, '_wpzf_fields', true );
		if ( ! is_array( $answers ) || ! $answers ) {
			return;
		}
		$existing = get_posts( array( 'post_type' => $type['slug'], 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::SUBMISSION, 'meta_value' => $post_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $existing ) {
			return;
		}

		$by_label = array();
		foreach ( $answers as $label => $value ) {
			$by_label[ self::normalize( (string) $label ) ] = array( (string) $label, is_array( $value ) ? implode( ', ', $value ) : (string) $value );
		}
		$values = array();
		$used   = array();
		foreach ( (array) $type['fields'] as $f ) {
			if ( 'status' === $f['key'] && 'crm' === $type['kind'] ) {
				continue;
			}
			foreach ( array( self::normalize( $f['label'] ), self::normalize( $f['key'] ) ) as $want ) {
				if ( isset( $by_label[ $want ] ) && ! isset( $used[ $want ] ) ) {
					$clean = self::clean_value( $f, $by_label[ $want ][1] );
					if ( ! is_wp_error( $clean ) && '' !== $clean ) {
						$values[ $f['key'] ] = $clean;
						$used[ $want ]       = true;
					}
					break;
				}
			}
		}
		foreach ( (array) $type['fields'] as $f ) {
			if ( 'email' !== $f['type'] || isset( $values[ $f['key'] ] ) ) {
				continue;
			}
			foreach ( $by_label as $norm => $pair ) {
				if ( ! isset( $used[ $norm ] ) && is_email( $pair[1] ) ) {
					$values[ $f['key'] ] = sanitize_email( $pair[1] );
					$used[ $norm ]       = true;
					break;
				}
			}
			break;
		}
		$other = array();
		foreach ( $by_label as $norm => $pair ) {
			if ( ! isset( $used[ $norm ] ) && '' !== $pair[1] ) {
				$other[ $pair[0] ] = $pair[1];
			}
		}
		if ( 'crm' === $type['kind'] ) {
			$values['status'] = self::status_choices( $type )[0] ?? '';
		}

		$id = wp_insert_post(
			wp_slash( array(
				'post_type'   => $type['slug'],
				'post_status' => empty( $type['public'] ) ? 'publish' : 'pending',
				'post_title'  => self::title_from( $type, $values ),
			) ),
			true
		);
		if ( is_wp_error( $id ) ) {
			return;
		}
		foreach ( $values as $key => $value ) {
			update_post_meta( $id, self::meta_key( $key ), $value );
		}
		if ( $other ) {
			update_post_meta( $id, self::OTHER, $other );
		}
		update_post_meta( $id, self::SUBMISSION, $post_id );
		$meta = get_post_meta( $post_id, '_wpzf_meta', true );
		if ( is_array( $meta ) && ! empty( $meta['referer'] ) ) {
			update_post_meta( $id, self::SOURCE, esc_url_raw( $meta['referer'] ) );
		}
	}

	/* ----- privacy: entries hold the email addresses people typed into a form ----- */

	public static function privacy_exporters( array $exporters ): array {
		$exporters['wpzoom-ai-connect-entries'] = array(
			'exporter_friendly_name' => __( 'Form entries (WPZOOM AI Connect)', 'wpzoom-ai-connect' ),
			'callback'               => array( __CLASS__, 'privacy_export' ),
		);
		return $exporters;
	}

	public static function privacy_erasers( array $erasers ): array {
		$erasers['wpzoom-ai-connect-entries'] = array(
			'eraser_friendly_name' => __( 'Form entries (WPZOOM AI Connect)', 'wpzoom-ai-connect' ),
			'callback'             => array( __CLASS__, 'privacy_erase' ),
		);
		return $erasers;
	}

	/** Entries whose email fields hold this address. */
	private static function entries_for_email( string $email ): array {
		$found = array();
		foreach ( self::all() as $slug => $type ) {
			foreach ( (array) $type['fields'] as $f ) {
				if ( 'email' !== $f['type'] ) {
					continue;
				}
				$ids = get_posts( array( 'post_type' => $slug, 'post_status' => 'any', 'numberposts' => 200, 'fields' => 'ids', 'meta_key' => self::meta_key( $f['key'] ), 'meta_value' => $email ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				foreach ( $ids as $id ) {
					$found[ $id ] = $type;
				}
			}
		}
		return $found;
	}

	public static function privacy_export( string $email, int $page = 1 ): array {
		$items = array();
		foreach ( self::entries_for_email( $email ) as $id => $type ) {
			$data = array();
			foreach ( (array) $type['fields'] as $f ) {
				$v = get_post_meta( $id, self::meta_key( $f['key'] ), true );
				if ( '' !== $v && null !== $v ) {
					$data[] = array( 'name' => $f['label'], 'value' => is_bool( $v ) ? ( $v ? 'Yes' : 'No' ) : (string) $v );
				}
			}
			$items[] = array( 'group_id' => 'wpzai-' . $type['slug'], 'group_label' => $type['plural'], 'item_id' => 'wpzai-' . $id, 'data' => $data );
		}
		return array( 'data' => $items, 'done' => true );
	}

	public static function privacy_erase( string $email, int $page = 1 ): array {
		$removed = false;
		foreach ( array_keys( self::entries_for_email( $email ) ) as $id ) {
			$removed = (bool) wp_delete_post( $id, true ) || $removed;
		}
		return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
