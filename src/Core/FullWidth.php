<?php
/**
 * The "Blicks full width" page template for classic themes.
 *
 * @package Blicks
 * @since 2.1.0
 */

declare(strict_types=1);

namespace Blicks\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pages built from Blicks blocks are designed edge to edge, but a classic theme gives a new page
 * its default layout, often with a sidebar. This template renders the theme's header and footer
 * around the page content alone, with no sidebar.
 *
 * Some themes also size their content column from their own per-page layout setting, read from
 * post meta. For the themes in {@see self::compat()}, a page on this template reads that setting
 * as the theme's "no sidebar" value, and any theme mods the entry names (a theme that boxes its
 * content in a container) read as the entry's values. Both are only ever filtered on read, never
 * written, so switching the page back to the default template restores the theme's own layout.
 *
 * Block themes are left alone: their templates are edited in the Site Editor, where a page's width
 * is already the theme's to decide.
 *
 * @since 2.1.0
 */
final class FullWidth {

	/** The value stored in `_wp_page_template`. */
	public const TEMPLATE = 'blicks-full-width';

	/** The wrapper class Blicks styles to the full width. */
	public const WRAPPER = 'bl-full-width';

	/**
	 * Classic themes whose per-page sidebar setting lives in post meta, keyed by theme slug.
	 * Checked against each theme's own code (`*_sidebar` functions in `inc/extras.php`).
	 */
	private const THEMES = [
		'travel-monster' => [
			'key' => '_travel_monster_sidebar_layout',
			'value' => 'no-sidebar',
			// Its content wrapper is `.container` (max-width) unless the page layout is stretched.
			'mods' => [ 'page_layout' => 'full_width_stretched' ],
		],
		'trailvista' => [
			'key' => '_trailvista_sidebar_layout',
			'value' => 'no-sidebar',
		],
		'travel-muni' => [
			'key' => '_travel_muni_sidebar_layout',
			'value' => 'no-sidebar',
		],
		'travel-booking' => [
			'key' => '_tb_sidebar_layout',
			'value' => 'no-sidebar',
		],
		'travel-agency' => [
			'key' => '_sidebar_layout',
			'value' => 'no-sidebar',
		],
	];

	/**
	 * The active theme's entry, resolved once per request.
	 *
	 * @var array{key: string, value: string, mods: array<string, mixed>}|false|null
	 */
	private static array|false|null $compat = null;

	/**
	 * Is the template offered here? Only on classic themes.
	 *
	 * @since 2.1.0
	 */
	public static function available(): bool {
		return ! wp_is_block_theme();
	}

	/**
	 * `theme_page_templates`: offer the template beside the theme's own.
	 *
	 * @since 2.1.0
	 *
	 * @param array<string, string> $templates
	 * @return array<string, string>
	 */
	public static function addTemplate( array $templates ): array {
		if ( self::available() ) {
			$templates[ self::TEMPLATE ] = __( 'Blicks full width', 'blicks' );
		}

		return $templates;
	}

	/**
	 * Does this post use the template?
	 *
	 * @since 2.1.0
	 */
	public static function uses( int $id ): bool {
		return $id > 0 && self::TEMPLATE === get_post_meta( $id, '_wp_page_template', true );
	}

	/**
	 * The template a post uses, as MCP tools report it: "full-width" for this one, "theme" for the
	 * theme's default, or the theme template's own name.
	 *
	 * @since 2.1.0
	 */
	public static function of( int $id ): string {
		$slug = (string) get_post_meta( $id, '_wp_page_template', true );

		if ( self::TEMPLATE === $slug ) {
			return 'full-width';
		}

		return '' === $slug || 'default' === $slug ? 'theme' : $slug;
	}

	/**
	 * The active theme's sidebar meta key and its "no sidebar" value, or null when Blicks knows
	 * none. A child theme matches by its own slug first, then its parent's.
	 *
	 * @since 2.1.0
	 *
	 * @return array{key: string, value: string, mods: array<string, mixed>}|null
	 */
	public static function compat(): ?array {
		if ( null === self::$compat ) {
			/**
			 * Classic themes whose per-page layout setting a page on the "Blicks full width"
			 * template should read as full width, keyed by theme (stylesheet or template) slug.
			 *
			 * Each entry names the post meta key the theme reads and the value that means "no
			 * sidebar", and optionally `mods`: theme mods to read differently on those pages (name
			 * => value), for a theme that boxes its content unless a layout mod says otherwise.
			 * Blicks filters both on read for pages on the template; it never writes them. Add
			 * entries before the front end renders.
			 *
			 * @since 2.1.0
			 *
			 * @param array<string, array{key: string, value: string, mods?: array<string, mixed>}> $themes
			 */
			$themes = apply_filters( 'blicks_full_width_theme_compat', self::THEMES );
			$entry = null;

			foreach ( [ get_stylesheet(), get_template() ] as $slug ) {
				if ( is_array( $themes ) && isset( $themes[ $slug ] ) ) {
					$entry = $themes[ $slug ];
					break;
				}
			}

			self::$compat = is_array( $entry ) && is_string( $entry['key'] ?? null ) && '' !== $entry['key'] && is_string( $entry['value'] ?? null )
				? [
					'key' => $entry['key'],
					'value' => $entry['value'],
					'mods' => is_array( $entry['mods'] ?? null ) ? $entry['mods'] : [],
				]
				: false;
		}

		return false === self::$compat ? null : self::$compat;
	}

	/**
	 * `get_post_metadata`: a page on the template reads the theme's sidebar setting as "no sidebar".
	 * Front end only, so the theme's own meta box still shows, and saves, what the author chose.
	 *
	 * @since 2.1.0
	 *
	 * @param mixed $value Null unless another filter answered first.
	 * @return mixed
	 */
	public static function themeMeta( mixed $value, int $id, string $key ): mixed {
		if ( null !== $value || '' === $key || '_wp_page_template' === $key || is_admin() ) {
			return $value;
		}

		$compat = self::compat();

		if ( null === $compat || $compat['key'] !== $key || ! self::uses( $id ) ) {
			return $value;
		}

		// `get_metadata()` takes the first element when a single value is asked for.
		return [ $compat['value'] ];
	}

	/**
	 * On a page on the template, read the active theme's compat mods as the entry sets them. Runs
	 * on `wp`, once the queried page is known.
	 *
	 * @since 2.1.0
	 */
	public static function applyMods(): void {
		$compat = self::compat();

		if ( null === $compat || [] === $compat['mods'] || ! self::isCurrent() ) {
			return;
		}

		foreach ( $compat['mods'] as $name => $value ) {
			add_filter( 'theme_mod_' . $name, static fn (): mixed => $value );
		}
	}

	/**
	 * Is the current request a page on the template, on a theme that offers it?
	 *
	 * @since 2.1.0
	 */
	public static function isCurrent(): bool {
		return self::available() && is_singular() && self::uses( (int) get_queried_object_id() );
	}

	/**
	 * `template_include`: render a page on the template with the plugin's file.
	 *
	 * @since 2.1.0
	 */
	public static function include( string $template ): string {
		$file = Plugin::path( 'templates/full-width.php' );

		return self::isCurrent() && is_readable( $file ) ? $file : $template;
	}

	/**
	 * The template's styles. The wrapper takes the whole width the theme's content area gives it,
	 * whatever the theme's own `.site-main` rules say for a sidebar layout; and a block directly in
	 * it that is not full width (`alignfull`, as a Section is by default) and sets no width or
	 * margin of its own sits at the content width, centred, rather than at the window's edge.
	 *
	 * The content width is `--bl-content-width`: the design system's content size, which follows
	 * the theme's `theme.json` content size, else 1200px — the width a Section's content keeps,
	 * so the two line up. Not the classic `$content_width`, which is a theme's text-column and
	 * embed width (780px on Travel Monster), far narrower than its pages. A theme overrides the
	 * variable on `.bl-full-width`.
	 *
	 * @since 2.1.0
	 */
	public static function css(): string {
		$wrapper = '.' . self::WRAPPER;
		// The style engine's width, max-width and margin classes, at every state and breakpoint.
		$own = '.alignfull,.bl-w,.bl-maw,.bl-mar,[class*="bl-w--"],[class*="bl-maw--"],[class*="bl-mar--"]';

		return $wrapper . '{--bl-content-width:var(--blicks-content-size,var(--wp--style--global--content-size,1200px));color:var(--blicks-color-foreground,inherit);display:block;float:none;width:100%;max-width:none;margin-inline:0;padding-inline:0}'
			. $wrapper . '>:where(:not(' . $own . ')){box-sizing:border-box;max-width:var(--bl-content-width);margin-inline:auto}'
			// A heading with no colour of its own takes its section's, not the theme's h1–h6 colour.
			. $wrapper . ' .bl-heading:not([class*="bl-tx"]){color:inherit}';
	}

	/**
	 * Forget the resolved theme entry. For tests.
	 *
	 * @since 2.1.0
	 */
	public static function reset(): void {
		self::$compat = null;
	}
}
