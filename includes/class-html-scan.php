<?php
/**
 * Extracts what compliance checks need from a page's HTML.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Html_Scan
 *
 * One pass over the HTML with WordPress's own HTML API
 * (WP_HTML_Tag_Processor::next_token(), available since WP 6.5) — no
 * regular-expression parsing of markup and no PHP extensions required.
 * The result is a plain array that GDPR, accessibility and consumer-law
 * checks read:
 *
 *   lang, title, viewport
 *   scripts   [ src, type, blocked, text, auto_block ]   (text: first 2 KB of inline code)
 *   iframes   [ src, blocked ]
 *   styles    [ href ]                       (stylesheets and preconnects)
 *   images    [ src, has_alt, alt, decorative ]
 *   links     [ href, name ]                 (name: accessible text)
 *   buttons   [ name ]
 *   fields    [ tag, type, labelled ]
 *   headings  [ level, text ]
 *   media     [ tag, autoplay, muted ]
 *   forms     [ fields: string[], has_privacy_link, has_checkbox, is_search, text ]
 *   text      visible text (first 200 KB), for phrase searches
 *
 * "blocked" marks scripts/iframes that a consent tool has neutralised
 * (type="text/plain", src moved to data-src, …): such a tag does not load
 * anything until the visitor agrees. Iframes and images inside <noscript>
 * are marked too, because browsers with JavaScript ignore them.
 */
class Erdo_CRAGuard_Html_Scan {

	const MAX_TEXT = 204800;

	/**
	 * Scan HTML.
	 *
	 * @param string $html        Page HTML.
	 * @param string $privacy_url Privacy policy URL, to detect links to it inside forms.
	 * @return array
	 */
	public static function scan( $html, $privacy_url = '' ) {
		$out = array(
			'lang'     => null,
			'title'    => '',
			'viewport' => null,
			'scripts'  => array(),
			'iframes'  => array(),
			'styles'   => array(),
			'images'   => array(),
			'links'    => array(),
			'buttons'  => array(),
			'fields'   => array(),
			'headings' => array(),
			'media'    => array(),
			'forms'    => array(),
			'text'     => '',
		);

		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || '' === (string) $html ) {
			return $out;
		}

		$p          = new WP_HTML_Tag_Processor( (string) $html );
		$open       = array(); // Stack of [ kind, index ] for elements collecting text.
		$label_for  = array();
		$in_label   = 0;
		$noscript   = false;
		$form_index = null;
		$text       = '';
		$privacy    = untrailingslashit( (string) $privacy_url );

		while ( $p->next_token() ) {
			$type = $p->get_token_type();

			if ( '#text' === $type ) {
				$chunk = $p->get_modifiable_text();
				if ( '' === trim( $chunk ) ) {
					continue;
				}
				if ( strlen( $text ) < self::MAX_TEXT ) {
					$text .= ' ' . $chunk;
				}
				self::append_text( $out, $open, $chunk );
				continue;
			}

			if ( '#tag' !== $type ) {
				continue;
			}

			$tag = $p->get_tag();

			if ( $p->is_tag_closer() ) {
				if ( 'LABEL' === $tag && $in_label > 0 ) {
					--$in_label;
				}
				if ( 'FORM' === $tag ) {
					$form_index = null;
				}
				if ( 'NOSCRIPT' === $tag ) {
					$noscript = false;
				}
				self::close( $open, $tag );
				continue;
			}

			switch ( $tag ) {
				case 'HTML':
					$lang        = $p->get_attribute( 'lang' );
					$out['lang'] = is_string( $lang ) ? trim( $lang ) : null;
					break;

				case 'NOSCRIPT':
					$noscript = true;
					break;

				case 'TITLE':
					$out['title'] = trim( $p->get_modifiable_text() );
					break;

				case 'META':
					if ( 'viewport' === strtolower( (string) $p->get_attribute( 'name' ) ) ) {
						$out['viewport'] = (string) $p->get_attribute( 'content' );
					}
					break;

				case 'SCRIPT':
					$src              = self::attr( $p, 'src' );
					$stype            = strtolower( self::attr( $p, 'type' ) );
					$out['scripts'][] = array(
						'src'        => $src,
						'type'       => $stype,
						'blocked'    => self::is_blocked_script( $p, $src, $stype ),
						'text'       => '' === $src ? self::cut( $p->get_modifiable_text(), 2048 ) : '',
						'auto_block' => 'auto' === strtolower( self::attr( $p, 'data-blockingmode' ) ),
					);
					break;

				case 'IFRAME':
					$src              = self::attr( $p, 'src' );
					$out['iframes'][] = array(
						'src'     => '' !== $src ? $src : self::attr( $p, 'data-src' ),
						'blocked' => $noscript || '' === $src || 'about:blank' === $src,
					);
					break;

				case 'LINK':
					$rel = strtolower( self::attr( $p, 'rel' ) );
					if ( preg_match( '/stylesheet|preconnect|dns-prefetch|preload/', $rel ) ) {
						$out['styles'][] = array( 'href' => self::attr( $p, 'href' ) );
					}
					break;

				case 'IMG':
					$alt             = $p->get_attribute( 'alt' );
					$hidden          = 'true' === strtolower( self::attr( $p, 'aria-hidden' ) ) || 'presentation' === strtolower( self::attr( $p, 'role' ) ) || 'none' === strtolower( self::attr( $p, 'role' ) );
					$out['images'][] = array(
						'src'        => self::attr( $p, 'src' ),
						'has_alt'    => null !== $alt,
						'alt'        => is_string( $alt ) ? $alt : '',
						'decorative' => $hidden || '' === $alt,
						'noscript'   => $noscript,
					);
					// An image's alt text names the link or button it sits in.
					if ( is_string( $alt ) && '' !== trim( $alt ) ) {
						self::append_text( $out, $open, $alt );
					}
					break;

				case 'A':
					if ( null !== $p->get_attribute( 'href' ) ) {
						$out['links'][] = array(
							'href' => self::attr( $p, 'href' ),
							'name' => self::aria_name( $p ),
							'aria' => '' !== self::aria_name( $p ),
						);
						$open[]         = array( 'A', count( $out['links'] ) - 1 );
						if ( null !== $form_index && '' !== $privacy && 0 === strpos( untrailingslashit( self::attr( $p, 'href' ) ), $privacy ) ) {
							$out['forms'][ $form_index ]['has_privacy_link'] = true;
						}
					}
					break;

				case 'BUTTON':
					$out['buttons'][] = array(
						'name' => self::aria_name( $p ),
						'aria' => '' !== self::aria_name( $p ),
					);
					$open[]           = array( 'BUTTON', count( $out['buttons'] ) - 1 );
					break;

				case 'H1':
				case 'H2':
				case 'H3':
				case 'H4':
				case 'H5':
				case 'H6':
					$out['headings'][] = array(
						'level' => (int) substr( $tag, 1 ),
						'text'  => '',
					);
					$open[]            = array( 'H', count( $out['headings'] ) - 1, $tag );
					break;

				case 'LABEL':
					++$in_label;
					$for = self::attr( $p, 'for' );
					if ( '' !== $for ) {
						$label_for[ $for ] = true;
					}
					break;

				case 'FORM':
					$out['forms'][] = array(
						'fields'           => array(),
						'has_privacy_link' => false,
						'has_checkbox'     => false,
						'is_search'        => 'search' === strtolower( self::attr( $p, 'role' ) ),
						'text'             => '',
					);
					$form_index     = count( $out['forms'] ) - 1;
					$open[]         = array( 'FORM', $form_index );
					break;

				case 'INPUT':
				case 'SELECT':
				case 'TEXTAREA':
					$ftype = 'INPUT' === $tag ? strtolower( self::attr( $p, 'type' ) ) : strtolower( $tag );
					$ftype = '' === $ftype ? 'text' : $ftype;
					if ( 'text' === $ftype && 's' === self::attr( $p, 'name' ) ) {
						$ftype = 'search'; // WordPress's search parameter; older themes use a plain text field.
					}
					if ( in_array( $ftype, array( 'hidden', 'submit', 'button', 'reset', 'image' ), true ) ) {
						if ( 'submit' === $ftype || 'button' === $ftype ) {
							$out['buttons'][] = array(
								'name' => '' !== self::attr( $p, 'value' ) ? self::attr( $p, 'value' ) : self::aria_name( $p ),
								'aria' => true,
							);
						}
						break;
					}
					$out['fields'][] = array(
						'tag'      => strtolower( $tag ),
						'type'     => $ftype,
						'id'       => self::attr( $p, 'id' ),
						'labelled' => $in_label > 0 || '' !== self::attr( $p, 'aria-label' ) || '' !== self::attr( $p, 'aria-labelledby' ) || '' !== self::attr( $p, 'title' ) || '' !== self::attr( $p, 'placeholder' ),
					);
					if ( null !== $form_index ) {
						$out['forms'][ $form_index ]['fields'][] = $ftype;
						if ( 'checkbox' === $ftype ) {
							$out['forms'][ $form_index ]['has_checkbox'] = true;
						}
					}
					break;

				case 'VIDEO':
				case 'AUDIO':
					$out['media'][] = array(
						'tag'      => strtolower( $tag ),
						'autoplay' => null !== $p->get_attribute( 'autoplay' ),
						'muted'    => null !== $p->get_attribute( 'muted' ),
					);
					break;
			}
		}

		// Fields labelled by <label for="id">.
		foreach ( $out['fields'] as $i => $field ) {
			if ( ! $field['labelled'] && '' !== $field['id'] && isset( $label_for[ $field['id'] ] ) ) {
				$out['fields'][ $i ]['labelled'] = true;
			}
		}

		foreach ( array( 'links', 'buttons', 'headings' ) as $key ) {
			foreach ( $out[ $key ] as $i => $row ) {
				$field                       = 'headings' === $key ? 'text' : 'name';
				$out[ $key ][ $i ][ $field ] = trim( preg_replace( '/\s+/', ' ', $row[ $field ] ) );
			}
		}

		$out['text'] = trim( preg_replace( '/\s+/', ' ', $text ) );

		return $out;
	}

	/**
	 * First bytes of a text without cutting a UTF-8 character in half: wpdb
	 * refuses to store such a string, and /u patterns never match it.
	 *
	 * @param string $text  Text.
	 * @param int    $bytes Maximum length in bytes.
	 * @return string
	 */
	public static function cut( $text, $bytes ) {
		$text = (string) $text;
		if ( strlen( $text ) <= $bytes ) {
			return $text;
		}
		// Step back over continuation bytes (10xxxxxx) to the start of a character.
		while ( $bytes > 0 && 0x80 === ( ord( $text[ $bytes ] ) & 0xC0 ) ) {
			--$bytes;
		}
		return substr( $text, 0, $bytes );
	}

	/**
	 * Add text to every open element that collects it.
	 *
	 * @param array  $out  Result (by reference).
	 * @param array  $open Open element stack.
	 * @param string $text Text.
	 */
	private static function append_text( array &$out, array $open, $text ) {
		foreach ( $open as $entry ) {
			list( $kind, $index ) = $entry;
			switch ( $kind ) {
				case 'A':
					if ( empty( $out['links'][ $index ]['aria'] ) ) {
						$out['links'][ $index ]['name'] .= ' ' . $text;
					}
					break;
				case 'BUTTON':
					if ( empty( $out['buttons'][ $index ]['aria'] ) ) {
						$out['buttons'][ $index ]['name'] .= ' ' . $text;
					}
					break;
				case 'H':
					$out['headings'][ $index ]['text'] .= ' ' . $text;
					break;
				case 'FORM':
					if ( strlen( $out['forms'][ $index ]['text'] ) < 4096 ) {
						$out['forms'][ $index ]['text'] .= ' ' . $text;
					}
					break;
			}
		}
	}

	/**
	 * Pop the most recent open element matching a closing tag.
	 *
	 * @param array  $open Stack (by reference).
	 * @param string $tag  Closing tag name.
	 */
	private static function close( array &$open, $tag ) {
		$kind = preg_match( '/^H[1-6]$/', $tag ) ? 'H' : $tag;
		for ( $i = count( $open ) - 1; $i >= 0; $i-- ) {
			if ( $open[ $i ][0] === $kind ) {
				array_splice( $open, $i, 1 );
				return;
			}
		}
	}

	/**
	 * Attribute as a string ('' when missing or boolean).
	 *
	 * @param WP_HTML_Tag_Processor $p    Processor.
	 * @param string                $name Attribute.
	 * @return string
	 */
	private static function attr( WP_HTML_Tag_Processor $p, $name ) {
		$value = $p->get_attribute( $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Name given by aria-label / aria-labelledby / title, if any.
	 *
	 * @param WP_HTML_Tag_Processor $p Processor.
	 * @return string
	 */
	private static function aria_name( WP_HTML_Tag_Processor $p ) {
		foreach ( array( 'aria-label', 'aria-labelledby', 'title' ) as $name ) {
			$value = self::attr( $p, $name );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Whether a script tag has been neutralised by a consent tool.
	 *
	 * @param WP_HTML_Tag_Processor $p     Processor.
	 * @param string                $src   src attribute.
	 * @param string                $stype type attribute.
	 * @return bool
	 */
	private static function is_blocked_script( WP_HTML_Tag_Processor $p, $src, $stype ) {
		if ( in_array( $stype, array( 'text/plain', 'text/template', 'text/x-template', 'javascript/blocked' ), true ) ) {
			return true;
		}
		// Consent tools that keep the type but move the URL out of src.
		return '' === $src && ( '' !== self::attr( $p, 'data-src' ) || '' !== self::attr( $p, 'data-cmplz-src' ) || '' !== self::attr( $p, 'data-borlabs-cookie-script-blocker-src' ) );
	}
}
