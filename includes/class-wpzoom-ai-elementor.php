<?php
/**
 * Pages built with Elementor's classic widgets (sections, columns, containers and widgets such as Heading,
 * Text Editor, Button, Image and the WPZOOM Elementor Addons), read as an outline and edited field by field.
 *
 * Only a widget's content fields are offered (its Content tab in the editor: text, links, images, galleries,
 * numbers and lists such as team-member profiles or pricing features), plus a section's background image or
 * video. Styling stays in Elementor. Which fields exist comes from Elementor's own control definitions, so
 * Elementor Pro and add-on widgets work too. Saving goes through Elementor's document save, which keeps a
 * revision, filters HTML for users without unfiltered_html and regenerates the page's CSS.
 *
 * Elementor 4's atomic elements are listed but not edited here: Elementor's own abilities handle those.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Elementor {

	/** Control types whose values are content an AI may change. */
	const CONTENT_TYPES = array( 'text', 'textarea', 'wysiwyg', 'url', 'media', 'gallery', 'number', 'repeater' );

	/** Section and container settings shown although Elementor puts them in the Style tab. */
	const BACKGROUND_FIELDS = array( 'background_image', 'background_video_link' );

	/** Longest text returned per field in the outline. */
	const MAX_TEXT = 600;

	public static function available(): bool {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' );
	}

	private static function unavailable() {
		return new WP_Error( 'wpzoom_no_elementor', 'Elementor is not active on this site.' );
	}

	/** The Elementor document of a post the current user may edit, or an error. */
	private static function document( int $post_id ) {
		if ( ! self::available() ) {
			return self::unavailable();
		}
		$post = get_post( $post_id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return new WP_Error( 'wpzoom_not_found', "No post with id {$post_id}.", array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'wpzoom_forbidden', 'You cannot edit this page.', array( 'status' => 403 ) );
		}
		$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );
		if ( ! $document || ! $document->is_built_with_elementor() ) {
			return new WP_Error( 'wpzoom_not_elementor', "Post {$post_id} is not built with Elementor; edit it with update_content.", array( 'status' => 400 ) );
		}
		return $document;
	}

	private static function is_atomic( array $element ): bool {
		return 0 === strpos( (string) ( $element['elType'] ?? '' ), 'e-' ) || 0 === strpos( (string) ( $element['widgetType'] ?? '' ), 'e-' );
	}

	/** An Elementor element object for raw element data, or null for unknown widgets (an add-on that was removed). */
	private static function instance( array $element ) {
		try {
			return \Elementor\Plugin::$instance->elements_manager->create_element_instance( $element );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** The content controls of an element: name => control, only those that apply with its current settings. */
	private static function controls( $instance, array $element ): array {
		$out      = array();
		$settings = $instance->get_settings();
		$is_box   = in_array( $element['elType'] ?? '', array( 'section', 'container', 'column' ), true );
		foreach ( $instance->get_controls() as $name => $control ) {
			$type = $control['type'] ?? '';
			if ( ! in_array( $type, self::CONTENT_TYPES, true ) || '_' === substr( (string) $name, 0, 1 ) ) {
				continue; // _element_id, _css_classes and other Advanced-tab fields
			}
			$content_tab = 'content' === ( $control['tab'] ?? 'content' );
			if ( ! $content_tab && ! ( $is_box && in_array( $name, self::BACKGROUND_FIELDS, true ) ) ) {
				continue;
			}
			if ( ! empty( $control['responsive'] ) && isset( $control['parent'] ) ) {
				continue; // _tablet / _mobile copies of a field
			}
			if ( ! $instance->is_control_visible( $control, $settings ) ) {
				continue;
			}
			$out[ $name ] = $control;
		}
		return $out;
	}

	private static function short( string $text ): string {
		$text = trim( $text );
		return strlen( $text ) > self::MAX_TEXT ? substr( $text, 0, self::MAX_TEXT ) . '…' : $text;
	}

	/** A field value as the outline shows it. */
	private static function show( array $control, $value ) {
		switch ( $control['type'] ) {
			case 'url':
				return is_array( $value ) ? (string) ( $value['url'] ?? '' ) : (string) $value;
			case 'media':
				if ( is_array( $value ) && ! empty( $value['url'] ) && empty( $value['id'] ) && false !== strpos( (string) $value['url'], 'elementor/assets/images/placeholder' ) ) {
					return null; // Elementor's grey placeholder: no image chosen
				}
				return is_array( $value ) && ! empty( $value['url'] ) ? array_filter( array( 'url' => $value['url'], 'id' => (int) ( $value['id'] ?? 0 ) ?: null, 'alt' => $value['alt'] ?? null ) ) : null;
			case 'gallery':
				return array_values( array_map( static function ( $item ) {
					return array_filter( array( 'url' => $item['url'] ?? '', 'id' => (int) ( $item['id'] ?? 0 ) ?: null ) );
				}, is_array( $value ) ? $value : array() ) );
			case 'repeater':
				$items = array();
				foreach ( is_array( $value ) ? $value : array() as $item ) {
					$row = array( '_id' => (string) ( $item['_id'] ?? '' ) );
					foreach ( (array) ( $control['fields'] ?? array() ) as $field_name => $field ) {
						$field = is_array( $field ) ? $field : array();
						$name  = is_string( $field_name ) ? $field_name : (string) ( $field['name'] ?? '' );
						if ( '' === $name || ! in_array( $field['type'] ?? '', self::CONTENT_TYPES, true ) || 'repeater' === $field['type'] ) {
							continue;
						}
						$shown = self::show( $field, $item[ $name ] ?? ( $field['default'] ?? '' ) );
						if ( null !== $shown && '' !== $shown && array() !== $shown ) {
							$row[ $name ] = $shown;
						}
					}
					$items[] = $row;
				}
				return $items;
			case 'wysiwyg':
			case 'textarea':
			case 'text':
				return self::short( is_scalar( $value ) ? (string) $value : '' );
			default:
				return is_scalar( $value ) ? $value : null;
		}
	}

	private static function label( $instance, array $element ): string {
		if ( 'widget' === ( $element['elType'] ?? '' ) ) {
			return method_exists( $instance, 'get_title' ) ? (string) $instance->get_title() : (string) ( $element['widgetType'] ?? 'Widget' );
		}
		return ucfirst( (string) ( $element['elType'] ?? 'element' ) );
	}

	/** One element of the outline, with its fields, or null when it has nothing to show. */
	private static function describe( array $element, bool $include_empty ) {
		if ( self::is_atomic( $element ) ) {
			return array(
				'id'     => (string) $element['id'],
				'type'   => (string) ( $element['widgetType'] ?? $element['elType'] ),
				'atomic' => true,
			);
		}
		$instance = self::instance( $element );
		if ( ! $instance ) {
			return array( 'id' => (string) $element['id'], 'type' => (string) ( $element['widgetType'] ?? $element['elType'] ), 'unknown' => 'Its widget is not registered (a plugin that adds it is inactive), so it cannot be read or changed.' );
		}
		$settings = $instance->get_settings();
		$fields   = array();
		foreach ( self::controls( $instance, $element ) as $name => $control ) {
			$value = self::show( $control, $settings[ $name ] ?? null );
			if ( ! $include_empty && ( null === $value || '' === $value || array() === $value ) ) {
				continue;
			}
			$fields[ $name ] = $value;
		}
		$is_widget = 'widget' === ( $element['elType'] ?? '' );
		if ( ! $fields && ( ! $is_widget || ! $include_empty ) ) {
			return null;
		}
		$out = array( 'id' => (string) $element['id'], 'type' => (string) ( $is_widget ? $element['widgetType'] : $element['elType'] ), 'label' => self::label( $instance, $element ) );
		if ( $fields ) {
			$out['fields'] = $fields;
		}
		return $out;
	}

	/** Widgets (and boxes with a background) under an element, depth first. */
	private static function flatten( array $elements, bool $include_empty, array &$out, int &$atomic, int $section = 0 ) {
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) || empty( $element['id'] ) ) {
				continue;
			}
			$number = $section ?: $index + 1;
			$item   = self::describe( $element, $include_empty );
			if ( $item ) {
				$out[] = array( 'section' => $number ) + $item;
				if ( ! empty( $item['atomic'] ) ) {
					++$atomic;
				}
			}
			if ( ! empty( $element['elements'] ) && ! self::is_atomic( $element ) ) {
				self::flatten( $element['elements'], $include_empty, $out, $atomic, $number );
			}
		}
	}

	/* ----- abilities ----- */

	/** Posts, pages and Elementor templates (headers, footers, popups...) built with Elementor. */
	public static function pages( array $in = array() ) {
		if ( ! self::available() ) {
			return self::unavailable();
		}
		$per_page = max( 1, min( 50, (int) ( $in['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $in['page'] ?? 1 ) );
		$args     = array(
			'post_type'      => 'any',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'meta_key'       => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => 'builder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! empty( $in['search'] ) ) {
			$args['s'] = (string) $in['search'];
		}
		$query = new WP_Query( $args + array( 'post_type' => array_merge( get_post_types( array( 'public' => true ) ), array( 'elementor_library' ) ) ) );
		$front = (int) get_option( 'page_on_front' );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$item = array(
				'post_id'  => $post->ID,
				'title'    => get_the_title( $post ),
				'type'     => $post->post_type,
				'status'   => $post->post_status,
				'modified' => $post->post_modified,
			);
			if ( 'elementor_library' === $post->post_type ) {
				$item['template_type'] = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			} else {
				$item['link'] = get_permalink( $post );
			}
			if ( $post->ID === $front ) {
				$item['homepage'] = true;
			}
			$items[] = $item;
		}
		return array(
			'total' => (int) $query->found_posts,
			'page'  => $page,
			'pages' => (int) $query->max_num_pages,
			'items' => $items,
			'note'  => 'Templates (type elementor_library) are Elementor Theme Builder parts such as the header, footer or a popup, used across the site.',
		);
	}

	/** The outline of one Elementor page: every widget with its id and content fields. */
	public static function get( array $in ) {
		$document = self::document( (int) ( $in['post_id'] ?? 0 ) );
		if ( is_wp_error( $document ) ) {
			return $document;
		}
		$post     = $document->get_post();
		$elements = (array) $document->get_elements_data();
		$items    = array();
		$atomic   = 0;
		self::flatten( $elements, ! empty( $in['include_empty'] ), $items, $atomic );

		$out = array(
			'post_id'           => $post->ID,
			'title'             => get_the_title( $post ),
			'link'              => get_permalink( $post ),
			'modified'          => $post->post_modified,
			'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
			'sections'          => count( $elements ),
			'elements'          => $items,
			'how_to_edit'       => 'Change fields with wpzoom/update-elementor-page: element id, then field name => new value, and pass "modified" as if_unmodified_since. Text fields take plain text (Text Editor "editor" fields take HTML); links take a URL; images take a media id or an image URL; lists (repeaters) take the full new list, keeping each item\'s _id. Only these content fields can be changed here; colors, fonts and spacing are set in Elementor.',
		);
		if ( $atomic ) {
			$out['atomic_note'] = "{$atomic} element(s) use Elementor 4's atomic elements, which this tool lists but does not change. Use Elementor's own abilities (elementor/manage-elements) for those, or the Elementor editor.";
		}
		return $out;
	}

	/** Finds an element by id in raw element data, by reference. */
	private static function &find( array &$elements, string $id ) {
		$none = null;
		foreach ( $elements as &$element ) {
			if ( isset( $element['id'] ) && (string) $element['id'] === $id ) {
				return $element;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = &self::find( $element['elements'], $id );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return $none;
	}

	/** A media value from a media id, an image URL, or { id, url, alt }. */
	private static function media( $value, $old ) {
		if ( null === $value || '' === $value ) {
			return array( 'url' => '', 'id' => '' );
		}
		$old = is_array( $old ) ? $old : array();
		if ( is_numeric( $value ) ) {
			$value = array( 'id' => (int) $value );
		} elseif ( is_string( $value ) ) {
			$value = array( 'url' => $value );
		}
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'wpzoom_bad_value', 'An image is a media id, an image URL, or { "id", "url", "alt" }.' );
		}
		$out = array( 'url' => '', 'id' => '', 'alt' => '', 'source' => 'library' );
		$url = ! empty( $value['id'] ) ? wp_get_attachment_url( (int) $value['id'] ) : false;
		if ( ! empty( $value['id'] ) && ! $url && empty( $value['url'] ) ) {
			return new WP_Error( 'wpzoom_bad_value', "No media with id {$value['id']}." );
		}
		if ( ! empty( $value['id'] ) && ! $url ) {
			// An image from imported demo content whose file is not in this Media Library: keep it as it was.
			$out = array( 'url' => esc_url_raw( (string) $value['url'] ), 'id' => (int) $value['id'], 'alt' => '', 'source' => 'library' );
		} elseif ( $url ) {
			$out['id']  = (int) $value['id'];
			$out['url'] = $url;
			$out['alt'] = (string) get_post_meta( (int) $value['id'], '_wp_attachment_image_alt', true );
		} elseif ( ! empty( $value['url'] ) ) {
			$url = esc_url_raw( (string) $value['url'] );
			$id  = attachment_url_to_postid( $url );
			$out = array( 'url' => $url, 'id' => $id ?: '', 'alt' => '', 'source' => $id ? 'library' : 'url' );
		}
		if ( isset( $value['alt'] ) ) {
			$out['alt'] = sanitize_text_field( (string) $value['alt'] );
		}
		return $out + array_intersect_key( $old, array( 'size' => true ) );
	}

	/** A new raw value for one field from what the AI sent, merged onto the old value. */
	private static function value( array $control, $value, $old, string $path ) {
		switch ( $control['type'] ) {
			case 'url':
				$old = is_array( $old ) ? $old : array( 'url' => '', 'is_external' => '', 'nofollow' => '' );
				if ( is_array( $value ) ) {
					if ( isset( $value['url'] ) ) {
						$value['url'] = esc_url_raw( (string) $value['url'] );
					}
					foreach ( array( 'is_external', 'nofollow' ) as $flag ) {
						if ( isset( $value[ $flag ] ) ) {
							$value[ $flag ] = $value[ $flag ] ? 'on' : '';
						}
					}
					return array_merge( $old, array_intersect_key( $value, array( 'url' => 1, 'is_external' => 1, 'nofollow' => 1 ) ) );
				}
				// Anchors (#section) and relative paths are valid links; esc_url_raw keeps both.
				return array_merge( $old, array( 'url' => '' === (string) $value ? '' : esc_url_raw( (string) $value ) ) );
			case 'media':
				return self::media( $value, $old );
			case 'gallery':
				if ( ! is_array( $value ) ) {
					return new WP_Error( 'wpzoom_bad_value', "{$path}: a gallery is a list of media ids or image URLs." );
				}
				$items = array();
				foreach ( $value as $item ) {
					$media = self::media( $item, null );
					if ( is_wp_error( $media ) ) {
						return $media;
					}
					$items[] = array( 'id' => $media['id'], 'url' => $media['url'] );
				}
				return $items;
			case 'number':
				return is_numeric( $value ) ? $value + 0 : ( '' === $value || null === $value ? '' : new WP_Error( 'wpzoom_bad_value', "{$path}: expected a number." ) );
			case 'repeater':
				return self::repeater( $control, $value, $old, $path );
			default:
				if ( ! is_scalar( $value ) && null !== $value ) {
					return new WP_Error( 'wpzoom_bad_value', "{$path}: expected text." );
				}
				// Text, textarea and WYSIWYG fields keep the HTML a post may hold (links, emphasis, line breaks)
				// and nothing else: no scripts, event handlers, iframes or styles.
				return wp_kses_post( (string) $value );
		}
	}

	/** The full new list of a repeater: items with an existing _id start from that item, new ones get an id. */
	private static function repeater( array $control, $value, $old, string $path ) {
		if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
			return new WP_Error( 'wpzoom_bad_value', "{$path}: a list is the full new list of items, each an object (keep \"_id\" for existing items)." );
		}
		$by_id  = array();
		$sample = array();
		foreach ( is_array( $old ) ? $old : array() as $item ) {
			if ( isset( $item['_id'] ) ) {
				$by_id[ (string) $item['_id'] ] = $item;
				$sample                         = $sample ?: $item;
			}
		}
		$fields = array();
		foreach ( (array) ( $control['fields'] ?? array() ) as $field_name => $field ) {
			$name = is_string( $field_name ) ? $field_name : (string) ( $field['name'] ?? '' );
			if ( '' !== $name && in_array( $field['type'] ?? '', self::CONTENT_TYPES, true ) && 'repeater' !== $field['type'] ) {
				$fields[ $name ] = $field;
			}
		}
		$out = array();
		foreach ( $value as $index => $item ) {
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'wpzoom_bad_value', "{$path}[{$index}]: each item is an object of field => value." );
			}
			$id = isset( $item['_id'] ) ? (string) $item['_id'] : '';
			if ( '' !== $id && ! isset( $by_id[ $id ] ) && isset( $item['_restore'] ) && is_array( $item['_restore'] ) ) {
				// Undo of a removal: the item exactly as it was, icons and styling included.
				$out[] = array( '_id' => $id ) + $item['_restore'];
				continue;
			}
			if ( '' !== $id && ! isset( $by_id[ $id ] ) ) {
				return new WP_Error( 'wpzoom_bad_value', "{$path}[{$index}]: no item with _id {$id}; leave _id out to add a new item." );
			}
			// A new item copies the look of the first existing one (its style settings), then takes the given fields.
			$base = '' !== $id ? $by_id[ $id ] : array_diff_key( $sample, $fields, array( '_id' => 1 ) );
			$row  = $base;
			foreach ( $item as $name => $field_value ) {
				if ( '_id' === $name || '_restore' === $name ) {
					continue;
				}
				if ( ! isset( $fields[ $name ] ) ) {
					return new WP_Error( 'wpzoom_bad_value', "{$path}[{$index}].{$name} cannot be changed here. Fields: " . implode( ', ', array_keys( $fields ) ) . '.' );
				}
				$new = self::value( $fields[ $name ], $field_value, $base[ $name ] ?? null, "{$path}[{$index}].{$name}" );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$row[ $name ] = $new;
			}
			$row['_id'] = '' !== $id ? $id : substr( md5( wp_generate_uuid4() ), 0, 7 );
			$out[]      = $row;
		}
		return $out;
	}

	/** The previous value of a field, in the shape update() accepts, for undo. */
	private static function previous( array $control, $old ) {
		switch ( $control['type'] ) {
			case 'url':
				return is_array( $old ) ? array_intersect_key( $old, array( 'url' => 1, 'is_external' => 1, 'nofollow' => 1 ) ) : array( 'url' => '' );
			case 'media':
				return is_array( $old ) && ! empty( $old['url'] ) ? array_filter( array( 'id' => (int) ( $old['id'] ?? 0 ) ?: null, 'url' => $old['url'], 'alt' => (string) ( $old['alt'] ?? '' ) ), static function ( $v ) { return null !== $v; } ) : '';
			case 'gallery':
				return array_values( array_map( static function ( $item ) {
					return ! empty( $item['id'] ) ? (int) $item['id'] : (string) ( $item['url'] ?? '' );
				}, is_array( $old ) ? $old : array() ) );
			case 'repeater':
				$items = array();
				foreach ( is_array( $old ) ? $old : array() as $item ) {
					$row = array( '_id' => (string) ( $item['_id'] ?? '' ) );
					foreach ( (array) ( $control['fields'] ?? array() ) as $field_name => $field ) {
						$name = is_string( $field_name ) ? $field_name : (string) ( $field['name'] ?? '' );
						if ( '' !== $name && array_key_exists( $name, $item ) && in_array( $field['type'] ?? '', self::CONTENT_TYPES, true ) && 'repeater' !== $field['type'] ) {
							$row[ $name ] = self::previous( $field, $item[ $name ] );
						}
					}
					$items[] = $row;
				}
				return $items;
			default:
				return is_scalar( $old ) ? $old : '';
		}
	}

	/**
	 * Changes content fields of widgets on one Elementor page and saves it through Elementor.
	 * Returns what changed and "previous": the same changes with the old values, which undo it.
	 */
	public static function update( array $in ) {
		$post_id  = (int) ( $in['post_id'] ?? 0 );
		$document = self::document( $post_id );
		if ( is_wp_error( $document ) ) {
			return $document;
		}
		$post = $document->get_post();
		if ( ! empty( $in['if_unmodified_since'] ) && (string) $in['if_unmodified_since'] !== $post->post_modified ) {
			return new WP_Error( 'wpzoom_edited_since', "The page was changed since you read it (now modified {$post->post_modified}). Read it again with wpzoom/get-elementor-page and redo the change.", array( 'status' => 409 ) );
		}
		$changes = (array) ( $in['changes'] ?? array() );
		if ( ! $changes ) {
			return new WP_Error( 'wpzoom_nothing', 'Pass "changes": a list of { "element_id", "fields": { field: value } }.', array( 'status' => 400 ) );
		}

		$elements = (array) $document->get_elements_data();
		$changed  = array();
		$previous = array();
		foreach ( $changes as $n => $change ) {
			$change = (array) $change;
			$id     = (string) ( $change['element_id'] ?? '' );
			$fields = (array) ( $change['fields'] ?? array() );
			$element = &self::find( $elements, $id );
			if ( null === $element ) {
				unset( $element );
				return new WP_Error( 'wpzoom_bad_element', "changes[{$n}]: no element with id \"{$id}\" on this page. Ids come from wpzoom/get-elementor-page.", array( 'status' => 400 ) );
			}
			if ( self::is_atomic( $element ) ) {
				unset( $element );
				return new WP_Error( 'wpzoom_atomic', "Element {$id} is an Elementor 4 atomic element; change it with Elementor's own abilities (elementor/manage-elements) or in the editor.", array( 'status' => 400 ) );
			}
			$instance = self::instance( $element );
			if ( ! $instance ) {
				unset( $element );
				return new WP_Error( 'wpzoom_unknown_widget', "Element {$id}'s widget is not registered (the plugin that adds it is inactive).", array( 'status' => 400 ) );
			}
			$controls = self::controls( $instance, $element );
			// Fields whose condition is not met right now are still allowed when the widget has them at all.
			$all      = $instance->get_controls();
			$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			$defaults = $instance->get_settings();
			$before   = array();
			foreach ( $fields as $name => $value ) {
				$control = $controls[ $name ] ?? null;
				if ( ! $control && isset( $all[ $name ] ) && in_array( $all[ $name ]['type'] ?? '', self::CONTENT_TYPES, true ) && 'content' === ( $all[ $name ]['tab'] ?? 'content' ) ) {
					$control = $all[ $name ];
				}
				if ( ! $control ) {
					$label = self::label( $instance, $element );
					unset( $element );
					return new WP_Error( 'wpzoom_bad_field', "changes[{$n}]: \"{$name}\" is not a content field of element {$id} ({$label}): colors, fonts and spacing are changed in Elementor. Fields: " . implode( ', ', array_keys( $controls ) ) . '.', array( 'status' => 400 ) );
				}
				$old = $settings[ $name ] ?? ( $defaults[ $name ] ?? null );
				$new = self::value( $control, $value, $old, "changes[{$n}].fields.{$name}" );
				if ( is_wp_error( $new ) ) {
					unset( $element );
					return $new;
				}
				$before[ $name ] = self::previous( $control, $old );
				if ( 'repeater' === $control['type'] && is_array( $old ) ) {
					$kept = array_column( $new, '_id' );
					foreach ( $old as $i => $old_item ) {
						if ( isset( $old_item['_id'] ) && ! in_array( $old_item['_id'], $kept, true ) ) {
							$before[ $name ][ $i ]['_restore'] = array_diff_key( $old_item, array( '_id' => 1 ) );
						}
					}
				}
				$settings[ $name ] = $new;
			}
			$element['settings'] = $settings;
			unset( $element );
			$changed[]  = array( 'element_id' => $id, 'fields' => array_keys( $fields ) );
			$previous[] = array( 'element_id' => $id, 'fields' => $before );
		}

		$saved = $document->save( array( 'elements' => $elements ) );
		if ( false === $saved ) {
			return new WP_Error( 'wpzoom_save_failed', 'Elementor did not save the page (it may be locked by someone editing it, or you lack permission).', array( 'status' => 500 ) );
		}
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		return array(
			'post_id'  => $post_id,
			'link'     => get_permalink( $post ),
			'modified' => $post->post_modified,
			'changed'  => $changed,
			'previous' => $previous,
			'note'     => 'Saved through Elementor: a revision was kept and the page\'s CSS is regenerated on the next visit.',
		);
	}
}
