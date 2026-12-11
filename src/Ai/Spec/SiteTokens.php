<?php
/**
 * A theme's own token slugs, written the way the inspector stores them.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Ai\Spec;

use Blicks\Ai\Catalog\ControlCatalog;
use Blicks\Style\Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrites a site token slug the style engine does not know into the variable that carries it.
 *
 * The engine resolves a bare slug only when it is in `tokens.json` (`sm`, `lg`, `primary`). A
 * site's scales can be the theme's own instead — Twenty Twenty-Five's font sizes are `small`,
 * `medium`, `large` and its spacing `20`…`80` — and `get-design-system` offers exactly those. Sent
 * as a bare slug, `small` is written raw and becomes the CSS keyword (13px, not the token), and
 * `50` becomes `50px`. The inspector avoids this by storing such a pick as
 * `var(--blicks-<category>-<slug>)` (`tokenStoreValue()` in `controls/token-utils.ts`); this
 * does the same for a layout an agent sends, so a slug from the design system always means the
 * token.
 *
 * Shadows keep the bare slug, as they do in the inspector: the shadow builder takes only an
 * engine slug or layers.
 *
 * Pure: the caller passes the site's catalogue (`Catalogue::catalogue()`).
 *
 * @since 2.0.0
 */
final class SiteTokens {

	/**
	 * The spec with every site-only slug in its style tree written as its variable.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, list<string|int>> $site Category → the slugs this site offers.
	 */
	public static function apply( BlockSpec $spec, array $site ): BlockSpec {
		if ( $spec->isOpaque() ) {
			return $spec;
		}

		$blicks = [];
		foreach ( $spec->blicks as $id => $tree ) {
			$category = self::category( (string) $id );
			$blicks[ $id ] = null === $category ? $tree : self::rewrite( $tree, $category, $site[ $category ] ?? [] );
		}

		return new BlockSpec(
			$spec->name,
			$spec->attributes,
			$blicks,
			array_map( static fn ( BlockSpec $child ): BlockSpec => self::apply( $child, $site ), $spec->innerBlocks ),
			$spec->markup
		);
	}

	/**
	 * The token category a control's slugs resolve against, or null when it has none.
	 *
	 * @since 2.0.0
	 */
	private static function category( string $id ): ?string {
		$control = ControlCatalog::get( $id );
		if ( null === $control ) {
			return null;
		}

		// A sides value with no category of its own reads the spacing scale, as the engine does.
		$category = $control['category'] ?? ( 'sides' === ( $control['valueShape'] ?? '' ) ? 'spacing' : null );

		return 'shadow' === $category ? null : $category;
	}

	/**
	 * Every string leaf of a value tree, rewritten when it is a slug only the site knows.
	 *
	 * @since 2.0.0
	 *
	 * @param list<string|int> $slugs
	 */
	private static function rewrite( mixed $value, string $category, array $slugs ): mixed {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = self::rewrite( $child, $category, $slugs );
			}

			return $value;
		}

		if ( ! is_string( $value ) || '' === $value || Tokens::isToken( $category, $value ) ) {
			return $value;
		}

		return in_array( $value, array_map( 'strval', $slugs ), true ) ? 'var(--blicks-' . $category . '-' . $value . ')' : $value;
	}
}
