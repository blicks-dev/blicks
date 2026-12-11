<?php
/**
 * What kses keeps of the style engine's inline output, for accounts without unfiltered_html.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Style;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The engine writes its values as `--bl-*` custom properties in the `style` attribute. Core's
 * `safecss_filter_attr()` drops any declaration whose value holds a function it does not know
 * (`rgb()`, `color-mix()`, `blur()`…), so a post saved by an Author or Contributor lost those
 * values and the block reopened as invalid. This allows exactly those declarations back, and only
 * them: the property must be the engine's own `--bl-*` (or the `filter` Image writes for Duotone
 * and Adjust), and every function left in the value must
 * be a colour, gradient, filter or easing function whose arguments are plain values, or a `url()`
 * to an http(s) address or a path on this site (no nested unknown function, no other URL scheme,
 * no comment, no `\ & = }`).
 *
 * @since 2.0.0
 */
final class SafeCss {

	/** Functions the engine writes inside `--bl-*` values. Core already allows var/calc/min/max/clamp/transforms. */
	private const FUNCTIONS = '(?:repeating-)?(?:linear|radial|conic)-gradient'
		. '|rgba?|hsla?|hwb|lab|lch|oklab|oklch|color-mix|color|light-dark'
		. '|blur|brightness|contrast|drop-shadow|grayscale|hue-rotate|invert|opacity|saturate|sepia'
		. '|cubic-bezier|steps';

	/** Plain value characters: words, numbers, units, percentages, hex colours, separators. */
	private const ARGS = '[\w\s.,%#+\-\/]*';

	/**
	 * A picture address, as a background layer writes it: http(s) or a root-relative path on this
	 * site (not a protocol-relative `//host`), optionally quoted, with no quote, bracket, backslash
	 * or space inside.
	 */
	private const URL = 'url\(\s*([\'"]?)(?:https?:\/\/|\/(?!\/))[^\'"()\\\\\s]+\1\s*\)';

	/**
	 * The `safecss_filter_attr_allow_css` filter.
	 *
	 * @since 2.0.0
	 *
	 * @param bool   $allow_css       Core's verdict.
	 * @param string $css_test_string The declaration, with the functions core trusts removed.
	 */
	public static function allow( bool $allow_css, string $css_test_string ): bool {
		if ( $allow_css ) {
			return true;
		}

		// The engine's own custom properties (names are case-sensitive and written lower-case), or
		// `filter`, which Image's Duotone and Adjust write on its picture.
		if ( 1 !== preg_match( '/^\s*(--bl-[a-z0-9-]+|filter)\s*:(.*)$/s', $css_test_string, $match ) ) {
			return false;
		}

		// Core itself already accepts and strips a `url()` in `filter` (it allows `filter:url(…)`
		// on its own), so only the functions next to it are judged here.
		$value = (string) preg_replace( '/(?<![\w-])' . self::URL . '/i', '', $match[2] );

		// Inside out: an innermost known function goes first, then the one that held it.
		do {
			$before = $value;
			$value  = (string) preg_replace( '/(?<![\w-])(?:' . self::FUNCTIONS . ')\(' . self::ARGS . '\)/i', '', $value );
		} while ( $value !== $before );

		return 0 === preg_match( '%[\\\\(&=}]|/\*%', $value );
	}

	/**
	 * The `safe_style_css` filter: the clip-to-text pair a gradient text fill writes, and the
	 * picture `filter` Image writes (its values are checked in {@see allow()}).
	 *
	 * @since 2.0.0
	 *
	 * @param array<int, string> $properties
	 * @return array<int, string>
	 */
	public static function properties( array $properties ): array {
		return array_values( array_unique( array_merge( $properties, [ 'background-clip', '-webkit-background-clip', '-webkit-text-fill-color', 'filter' ] ) ) );
	}
}
