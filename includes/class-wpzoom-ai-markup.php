<?php
/**
 * Keeps the parts of a post an edit did not touch exactly as they were.
 *
 * The connection never has `unfiltered_html`, so WordPress filters everything it saves (wp_kses). That removes scripts
 * and other code, but it also rewrites harmless markup (attribute order, quotes, self-closing tags) and strips an embed
 * the site owner put on the page, even when the edit was elsewhere and even when the save is an undo.
 *
 * After WordPress filtered a post the connection saves, this decides what to store:
 *   - markup where the filter changed only the way it is written: as it was sent;
 *   - a top-level block that is already on the post, letter for letter: as it is there;
 *   - the version the connection itself replaced with its last save (an undo): as it was;
 *   - everything else: as WordPress filtered it.
 * So nothing the filter removes gets onto a site unless it was already in that post.
 *
 * @package WPZOOM_AI_Connect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPZOOM_AI_Markup {

	/** Post meta: hashes of the content the connection's last save replaced, and of what it saved. */
	const META = '_wpzoom_ai_connect_replaced';

	/** Top-level block delimiters, as WP_Block_Parser reads them. */
	const DELIMITER = '/<!--\s+(?P<closer>\/)?wp:(?P<name>[a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	public static function init() {
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'remember' ), 10, 3 );
	}

	/**
	 * @param array $data        Slashed post data, already filtered.
	 * @param array $postarr     Slashed post data, sanitized.
	 * @param array $unsanitized Slashed post data as it was sent.
	 * @return array
	 */
	public static function keep( $data, $postarr, $unsanitized = array() ) {
		if ( ! WPZOOM_AI_Scope::is_connector_request() || ! is_array( $unsanitized ) || ! is_string( $unsanitized['post_content'] ?? null ) || false === has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return $data;
		}
		$sent  = wp_unslash( $unsanitized['post_content'] );
		$saved = wp_unslash( $data['post_content'] );
		// Only the difference kses made is decided here. When another filter changed the content too, it stays.
		if ( $sent === $saved || self::filtered( $sent ) !== $saved ) {
			return $data;
		}
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		$post    = $post_id ? get_post( $post_id ) : null;
		$keep    = self::resolve( $sent, $saved, $post ? (string) $post->post_content : '', $post_id );
		if ( $keep !== $saved ) {
			$data['post_content'] = wp_slash( $keep );
		}
		return $data;
	}

	/** Remembers what the connection's save replaced, when putting that back would be filtered. */
	public static function remember( $post_id, $after, $before ) {
		if ( ! WPZOOM_AI_Scope::is_connector_request() || $after->post_content === $before->post_content ) {
			return;
		}
		if ( self::filtered( $before->post_content ) === $before->post_content ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, self::hash( $before->post_content ) . ':' . self::hash( $after->post_content ) );
	}

	private static function resolve( string $sent, string $saved, string $stored, int $post_id ): string {
		if ( $sent === $stored || self::same_markup( $sent, $saved ) ) {
			return $sent;
		}
		if ( $post_id && self::hash( $sent ) . ':' . self::hash( $stored ) === get_post_meta( $post_id, self::META, true ) ) {
			return $sent;
		}
		$chunks = self::chunks( $sent );
		$known  = self::chunks( $stored );
		if ( null === $chunks || null === $known ) {
			return $saved;
		}
		$known = array_flip( $known );
		$out   = '';
		foreach ( $chunks as $chunk ) {
			$filtered = self::filtered( $chunk );
			$out     .= ( isset( $known[ $chunk ] ) && self::closed( $chunk ) ) || self::same_markup( $chunk, $filtered ) ? $chunk : $filtered;
		}
		return $out;
	}

	/** Content as the filter for the connection's saves leaves it. */
	private static function filtered( string $content ): string {
		return wp_unslash( convert_invalid_entities( wp_filter_post_kses( wp_slash( $content ) ) ) );
	}

	private static function hash( string $content ): string {
		return hash( 'sha256', $content );
	}

	/** The content cut at its top-level blocks, with the text between them; null when the blocks do not add up. */
	private static function chunks( string $content ): ?array {
		if ( false === preg_match_all( self::DELIMITER, $content, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$out   = array();
		$depth = 0;
		$from  = 0;
		foreach ( $found as $match ) {
			$at  = $match[0][1];
			$end = $at + strlen( $match[0][0] );
			if ( '' !== ( $match['closer'][0] ?? '' ) ) {
				if ( --$depth < 0 ) {
					return null;
				}
			} else {
				if ( 0 === $depth && $at > $from ) {
					$out[] = substr( $content, $from, $at - $from );
					$from  = $at;
				}
				if ( '' === ( $match['void'][0] ?? '' ) ) {
					++$depth;
					continue;
				}
			}
			if ( 0 === $depth ) {
				$out[] = substr( $content, $from, $end - $from );
				$from  = $end;
			}
		}
		if ( 0 !== $depth ) {
			return null;
		}
		if ( $from < strlen( $content ) ) {
			$out[] = substr( $content, $from );
		}
		return $out;
	}

	/** Whether a chunk ends in plain HTML, so that nothing placed after it could be read as part of a script or comment. */
	private static function closed( string $chunk ): bool {
		foreach ( array( 'script', 'style', 'textarea', 'title', 'iframe', 'noscript', 'noembed', 'noframes', 'xmp', 'template', 'svg', 'math' ) as $tag ) {
			if ( preg_match_all( '#<' . $tag . '(?=[\s/>])#i', $chunk ) !== preg_match_all( '#</' . $tag . '(?=[\s/>])#i', $chunk ) ) {
				return false;
			}
		}
		if ( false !== stripos( $chunk, '<plaintext' ) || substr_count( $chunk, '<!--' ) !== substr_count( $chunk, '-->' ) ) {
			return false;
		}
		$tags = new WP_HTML_Tag_Processor( $chunk );
		while ( $tags->next_token() ) {
			continue;
		}
		return ! $tags->paused_at_incomplete_token();
	}

	/** Whether two pieces of HTML are the same to a browser and to the block parser, however they are written. */
	private static function same_markup( string $a, string $b ): bool {
		if ( $a === $b ) {
			return true;
		}
		if ( false !== strpos( $a, "\0" ) ) {
			return false;
		}
		$one = self::tokens( $a );
		return null !== $one && self::tokens( $b ) === $one;
	}

	/** HTML as a list of what a browser reads; null for anything unusual, which is then treated as different. */
	private static function tokens( string $html ): ?array {
		$p    = new WP_HTML_Tag_Processor( $html );
		$out  = array();
		$text = '';
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				$text .= $p->get_modifiable_text();
				continue;
			}
			if ( '' !== $text ) {
				$out[] = array( 'text', $text );
				$text  = '';
			}
			if ( '#comment' === $type && WP_HTML_Tag_Processor::COMMENT_AS_HTML_COMMENT === $p->get_comment_type() ) {
				$comment = $p->get_modifiable_text();
				if ( preg_match( '/^\s+(\/?wp:\S+)\s+({.*})\s+(\/?)$/s', $comment, $m ) ) {
					$attrs = json_decode( $m[2], true );
					if ( null === $attrs ) {
						return null;
					}
					$out[] = array( 'block', $m[1], $attrs, $m[3] );
				} else {
					$out[] = array( 'comment', $comment );
				}
				continue;
			}
			$tag = $p->get_tag();
			if ( '#tag' !== $type || in_array( $tag, array( 'SVG', 'MATH', 'NOSCRIPT', 'PLAINTEXT', 'TEMPLATE' ), true ) ) {
				return null;
			}
			if ( $p->is_tag_closer() ) {
				$out[] = array( 'close', $tag );
				continue;
			}
			$attrs = array();
			foreach ( (array) $p->get_attribute_names_with_prefix( '' ) as $name ) {
				$value = $p->get_attribute( $name );
				if ( is_string( $value ) && strpbrk( $value, '<>' ) ) {
					return null; // Harmless to a browser, but not to code that reads HTML with patterns.
				}
				$attrs[ $name ] = 'style' === $name && is_string( $value ) ? self::style( $value ) : ( true === $value ? '' : $value );
			}
			ksort( $attrs );
			$out[] = array( 'open', $tag, $attrs, $p->get_modifiable_text() );
		}
		if ( $p->paused_at_incomplete_token() ) {
			return null;
		}
		if ( '' !== $text ) {
			$out[] = array( 'text', $text );
		}
		return $out;
	}

	/** A style attribute without the spacing kses may change. Values with quotes or brackets are compared as they are. */
	private static function style( string $css ): string {
		if ( preg_match( '/["\'(\\\\]/', $css ) ) {
			return $css;
		}
		$rules = array();
		foreach ( explode( ';', $css ) as $rule ) {
			if ( '' !== trim( $rule ) ) {
				$rules[] = preg_replace( '/^\s*([^:]*?)\s*:\s*(.*?)\s*$/s', '$1:$2', $rule );
			}
		}
		return implode( ';', $rules );
	}
}
