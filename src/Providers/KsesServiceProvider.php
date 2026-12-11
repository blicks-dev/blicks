<?php
/**
 * Keeps the markup and inline styles Blicks blocks save through kses.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\ServiceProvider;
use Blicks\Core\Attributes\Filter;
use Blicks\Style\SafeCss;

/**
 * Accounts without unfiltered_html (Authors, Contributors, Editors on multisite) have their post
 * content run through kses on save. Without these filters it removed what Blicks blocks write, so
 * the block lost its look and reopened as invalid:
 *
 *  - the style engine's `--bl-*` values that use colour or filter functions ({@see SafeCss});
 *  - the inline icon SVG of Icon, Button and Menu link.
 *
 * Both lists are closed: they allow what the blocks write and nothing that can run script.
 *
 * @since 2.0.0
 */
final class KsesServiceProvider extends ServiceProvider {

	/**
	 * The shapes the icon registry draws, with their geometry and paint attributes only: no
	 * `script`, `foreignObject`, `use`, `a`, `style` or event attributes.
	 */
	private const SVG = [
		'svg' => [
			'viewbox' => true,
			'xmlns' => true,
			'fill' => true,
			'stroke' => true,
			'stroke-width' => true,
			'stroke-linecap' => true,
			'stroke-linejoin' => true,
			'width' => true,
			'height' => true,
			'class' => true,
			'role' => true,
			'aria-hidden' => true,
			'aria-label' => true,
			'focusable' => true,
			'style' => true,
		],
		// Image's Duotone: a hidden filter definition the picture's `filter: url(#…)` points at.
		'defs' => [],
		'filter' => [
			'id' => true,
		],
		'fecolormatrix' => [
			'color-interpolation-filters' => true,
			'type' => true,
			'values' => true,
		],
		'fecomponenttransfer' => [
			'color-interpolation-filters' => true,
		],
		'fefuncr' => [
			'type' => true,
			'tablevalues' => true,
		],
		'fefuncg' => [
			'type' => true,
			'tablevalues' => true,
		],
		'fefuncb' => [
			'type' => true,
			'tablevalues' => true,
		],
		'g' => [
			'fill' => true,
			'stroke' => true,
			'stroke-width' => true,
		],
		'path' => [
			'd' => true,
			'fill' => true,
			'stroke' => true,
			'stroke-width' => true,
			'opacity' => true,
		],
		'circle' => [
			'cx' => true,
			'cy' => true,
			'r' => true,
			'fill' => true,
			'stroke' => true,
		],
		'ellipse' => [
			'cx' => true,
			'cy' => true,
			'rx' => true,
			'ry' => true,
			'fill' => true,
			'stroke' => true,
		],
		'rect' => [
			'x' => true,
			'y' => true,
			'width' => true,
			'height' => true,
			'rx' => true,
			'ry' => true,
			'fill' => true,
			'stroke' => true,
		],
		'line' => [
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
			'stroke' => true,
		],
		'polyline' => [
			'points' => true,
			'fill' => true,
			'stroke' => true,
		],
		'polygon' => [
			'points' => true,
			'fill' => true,
			'stroke' => true,
		],
	];

	/**
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $tags
	 * @return array<string, mixed>
	 */
	#[Filter( 'wp_kses_allowed_html', priority: 10, args: 2 )]
	public function allowedHtml( array $tags, mixed $context ): array {
		if ( 'post' !== $context ) {
			return $tags;
		}

		foreach ( self::SVG as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( is_array( $tags[ $tag ] ?? null ) ? $tags[ $tag ] : [], $attributes );
		}

		// Image's "Load right away" writes `fetchpriority="high"` beside `loading="eager"`.
		$tags['img'] = array_merge( is_array( $tags['img'] ?? null ) ? $tags['img'] : [], [ 'fetchpriority' => true ] );

		return $tags;
	}

	/**
	 * @since 2.0.0
	 */
	#[Filter( 'safecss_filter_attr_allow_css', priority: 10, args: 2 )]
	public function allowCss( bool $allow_css, string $css_test_string ): bool {
		return SafeCss::allow( $allow_css, $css_test_string );
	}

	/**
	 * @since 2.0.0
	 *
	 * @param array<int, string> $properties
	 * @return array<int, string>
	 */
	#[Filter( 'safe_style_css', priority: 10, args: 1 )]
	public function safeStyleCss( array $properties ): array {
		return SafeCss::properties( $properties );
	}
}
