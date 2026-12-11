<?php
/**
 * Wires the runtime style layer.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\BlockSupport;
use Blicks\Core\ServiceProvider;
use Blicks\Core\Attributes\Action;
use Blicks\Core\Attributes\Filter;
use Blicks\Core\Assets\Asset;
use Blicks\Core\Plugin as BasePlugin;
use Blicks\DesignSystem\CssVariables;
use Blicks\DesignSystem\Keyframes;
use Blicks\Style\ElementStyle;
use Blicks\Style\ListMarkers;
use Blicks\Style\ScopedCss;
use Blicks\Style\Sanitize;

/**
 * Wires the runtime style layer:
 *
 *  - Enqueues the compiled runtime stylesheet (build/runtime.css) on both the
 *    front end and the block editor.
 *  - Collects, during render, each block's engine-emitted scoped CSS (tier-3
 *    pseudo-elements / container queries / @property / keyframes), then attaches the deduped
 *    accumulation to a registered stylesheet handle in the footer. Dynamic blocks also queue
 *    their scoped CSS via ElementStyle::blockProps(); ScopedCss dedupes the overlap.
 */
final class StyleServiceProvider extends ServiceProvider {

	/**
	 * Enqueue the static runtime stylesheet. `enqueue_block_assets` fires on BOTH the front end
	 * and inside the editor canvas iframe, so the consumer classes are available everywhere a
	 * Blicks block renders — with one registration.
	 */
	#[Action( 'enqueue_block_assets' )]
	public function enqueueRuntimeStyles(): void {
		$this->enqueueRuntime();
	}

	/**
	 * Collect a block's scoped CSS during render: the engine's tier-3 rules (pseudo-elements,
	 * container queries, @property, keyframes). Returns the block
	 * content unchanged (registered as a render_block filter). Covers static blocks, whose saved
	 * markup carries classes + vars but not scoped rules.
	 *
	 * @param string               $block_content
	 * @param array<string, mixed> $block
	 */
	/**
	 * Drop the whitespace saved between a Blicks block's children.
	 *
	 * The serializer writes a blank line between sibling blocks. Between block-level children it
	 * is invisible, but between inline ones — a row of span boxes, text runs inside a span — it is a
	 * space: "attention ," on the page where the editor, which renders no such text, shows
	 * "attention,". Only the chunks that are nothing but whitespace and sit between two children
	 * go, so the block's own markup and its text are untouched.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $block
	 * @return array<string, mixed>
	 */
	#[Filter( 'render_block_data', priority: 10, args: 1 )]
	public function collapseBetweenChildren( array $block ): array {
		$content = $block['innerContent'] ?? null;

		if ( ! is_array( $content ) || [] === $content || ! str_starts_with( (string) ( $block['blockName'] ?? '' ), 'blicks/' ) ) {
			return $block;
		}

		$block['innerContent'] = self::withoutGaps( $content );

		return $block;
	}

	/**
	 * Inner content with the whitespace around the block's element and between two of its
	 * children removed.
	 *
	 * @since 2.0.0
	 *
	 * @param list<string|null> $content
	 * @return list<string|null>
	 */
	public static function withoutGaps( array $content ): array {
		$last = count( $content ) - 1;

		// Each block is also saved with a newline either side of its own element; outside the
		// element it is nothing but a space between two inline neighbours.
		if ( is_string( $content[0] ) ) {
			$content[0] = ltrim( $content[0] );
		}
		if ( is_string( $content[ $last ] ) ) {
			$content[ $last ] = rtrim( $content[ $last ] );
		}

		foreach ( $content as $i => $chunk ) {
			if ( is_string( $chunk ) && $i > 0 && $i < $last && null === $content[ $i - 1 ] && null === $content[ $i + 1 ] && '' === trim( $chunk ) ) {
				$content[ $i ] = '';
			}
		}

		return $content;
	}

	/**
	 * @since 1.0.0
	 * @since 2.0.0 Enqueues the interactions runtime for blocks with `data-bl-do`; uses `BlockSupport::usesBlicks()`.
	 */
	#[Action( 'render_block', priority: 10, args: 2 )]
	public function collectScopedCss( string $block_content, array $block ): string {
		$name = $block['blockName'] ?? '';

		if ( ! is_string( $name ) || ! BlockSupport::usesBlicks( $name ) ) {
			return $block_content;
		}

		$attributes = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [];
		$uniqueId   = is_string( $attributes['uniqueId'] ?? null ) ? $attributes['uniqueId'] : '';

		// Programmatic content (finalizer / AI createBlock / patterns) often has no uniqueId
		// because that's assigned by an editor edit effect. Scoped tier-3 rules
		// (::before/::after, @container, break-inside, @property) key to `.bl-{uniqueId}`, so
		// without one they would silently vanish. Derive a STABLE id from the block's styling so
		// the scoped rule and an injected wrapper class agree; identical config → identical id,
		// which is correct (same scoped output). Editor-authored blocks keep their real uniqueId.
		$injectId = '';
		$scopeId  = '' !== $uniqueId ? $uniqueId : self::derivedScopeId( $attributes );

		// Engine-emitted scoped rules (selectorSuffix / atRule / @property / keyframes).
		$blicks = $attributes['blicks'] ?? null;
		if ( is_array( $blicks ) ) {
			$built = ElementStyle::build( $blicks, $scopeId );
			if ( ! empty( $built['scopedCss'] ) ) {
				ScopedCss::addMany( $built['scopedCss'] );
				if ( '' === $uniqueId ) {
					$injectId = $scopeId;
				}
			}
		}

		$attrPairs = Sanitize::attributes( $attributes['htmlAttributes'] ?? null );

		// A block with an interaction needs the small runtime that runs it, on this page only.
		if ( isset( $attrPairs['data-bl-do'] ) ) {
			self::enqueueInteractions();
		}
		if ( '' !== $injectId || [] !== $attrPairs ) {
			$block_content = self::updateWrapperAttributes( $block_content, $injectId, $attrPairs );
		}

		return $block_content;
	}

	/**
	 * An icon List draws its markers from one rule per icon on the page (see ListMarkers).
	 *
	 * @since 2.0.0
	 */
	#[Action( 'render_block', priority: 10, args: 2 )]
	public function collectListMarkers( string $block_content, array $block ): string {
		ListMarkers::collect( $block );

		return $block_content;
	}

	/**
	 * The interactions runtime (resources/runtime/interactions.ts), in the footer, once.
	 *
	 * @since 2.0.0
	 */
	private static function enqueueInteractions(): void {
		if ( wp_script_is( 'blicks-interactions', 'enqueued' ) || ! file_exists( BasePlugin::path( 'build/interactions.js' ) ) ) {
			return;
		}

		$asset = is_readable( BasePlugin::path( 'build/interactions.asset.php' ) ) ? include BasePlugin::path( 'build/interactions.asset.php' ) : [];

		wp_enqueue_script(
			'blicks-interactions',
			BasePlugin::url( 'build/interactions.js' ),
			[],
			is_array( $asset ) ? (string) ( $asset['version'] ?? '' ) : '',
			true
		);
	}

	/**
	 * Add generated scope classes and custom attributes to the rendered wrapper tag.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string,string> $attrPairs
	 */
	private static function updateWrapperAttributes( string $blockContent, string $injectId, array $attrPairs ): string {
		$processor = new \WP_HTML_Tag_Processor( $blockContent );
		if ( ! $processor->next_tag() ) {
			return $blockContent;
		}

		// The saved wrapper lacks `bl-{scopeId}` (no uniqueId at save time); add it so the
		// scoped selector matches. Front-end only — saved markup is untouched, so no recovery.
		if ( '' !== $injectId ) {
			$processor->add_class( 'bl-' . $injectId );
		}

		// Custom attributes (Advanced ▸ Custom attributes) — authoritative server-side gate.
		// Validated here and injected into the wrapper's opening tag; saved markup never carries
		// them, so this is the one place they're emitted (static + dynamic blocks alike).
		foreach ( $attrPairs as $attrName => $attrValue ) {
			$processor->set_attribute( $attrName, $attrValue );
		}

		return $processor->get_updated_html();
	}

	/**
	 * A stable scope id derived from a block's styling, for content that has no editor-assigned
	 * uniqueId. Prefixed `g` (generated) so it is a valid CSS ident and never collides with an
	 * editor id. Identical styling yields the same id, which is correct — the scoped output is
	 * identical, and ScopedCss dedupes the rule.
	 *
	 * @param array<string, mixed> $attributes
	 */
	private static function derivedScopeId( array $attributes ): string {
		$seed = wp_json_encode( [ 'b' => $attributes['blicks'] ?? null ] );

		return 'g' . substr( md5( (string) $seed ), 0, 8 );
	}

	/**
	 * Register the src-less handle that carries the per-page scoped CSS. Registering early means
	 * the handle exists whether or not any Blicks block ends up on the page; nothing is printed
	 * unless CSS is actually attached to it in the footer.
	 */
	#[Action( 'wp_enqueue_scripts', priority: 5 )]
	public function registerInlineStyleHandle(): void {
		wp_register_style( 'blicks-inline', false, [], BasePlugin::version() );
	}

	/**
	 * Attach the accumulated scoped CSS to the `blicks-inline` handle. This runs in `wp_footer`
	 * because the rules are only known after every block has rendered; core prints styles
	 * enqueued this late via `print_late_styles()`, which `_wp_footer_scripts()` calls from
	 * `wp_print_footer_scripts` (wp_footer, priority 20).
	 */
	#[Action( 'wp_footer', priority: 5 )]
	public function printInlineCss(): void {
		$css = ScopedCss::css();
		if ( '' === $css ) {
			return;
		}

		// `wp_enqueue_scripts` does not fire on every request that can still render blocks
		// (feeds, some REST previews), so make sure the handle exists before enqueuing it.
		if ( ! wp_style_is( 'blicks-inline', 'registered' ) ) {
			wp_register_style( 'blicks-inline', false, [], BasePlugin::version() );
		}

		wp_enqueue_style( 'blicks-inline' );
		wp_add_inline_style( 'blicks-inline', Sanitize::styleTagContent( $css ) );
	}

	private function enqueueRuntime(): void {
		if ( ! file_exists( BasePlugin::path( 'build/runtime.css' ) ) ) {
			return;
		}

		// Versioned by the file's OWN mtime, not the plugin version — a CSS-only rebuild between
		// releases leaves the version unchanged, so a browser keeps the stale stylesheet. Falls
		// back to the plugin version: filemtime() returns false on failure, and an empty version
		// makes WordPress omit the `ver` argument entirely, which caches the file forever.
		$mtime = filemtime( BasePlugin::path( 'build/runtime.css' ) );

		Asset::style( 'blicks-runtime', BasePlugin::url( 'build/runtime.css' ) )
			->version( (string) ( $mtime ? $mtime : BasePlugin::version() ) )
			->addInlineStyle( Sanitize::styleTagContent( CssVariables::css() . "\n" . Keyframes::css() ) )
			->enqueue();
	}
}
