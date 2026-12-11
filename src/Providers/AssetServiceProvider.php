<?php
/**
 * Enqueues the front-end and admin asset bundles.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\ServiceProvider;
use Blicks\Core\Attributes\Action;
use Blicks\Core\Assets\Asset;
use Blicks\Core\Plugin as BasePlugin;
use Blicks\DesignSystem\CssVariables;
use Blicks\DesignSystem\Keyframes;
use Blicks\Style\Sanitize;

/**
 * Enqueues the front-end and admin scripts and stylesheets.
 *
 * @since 1.0.0
 */
final class AssetServiceProvider extends ServiceProvider {

	#[Action( 'wp_enqueue_scripts' )]
	public function enqueueFrontend(): void {
		$asset = $this->assetManifest( 'index' );

		// Blocks render as plain HTML and CSS, so the front-end entry is CSS-only and the build
		// emits no script for it. Enqueue one only if a future entry actually produces JS —
		// otherwise every page would carry a <script> tag for a file that does not exist.
		if ( file_exists( BasePlugin::path( 'build/index.js' ) ) ) {
			Asset::script( 'blicks', BasePlugin::url( 'build/index.js' ) )
				->deps( ...$asset['dependencies'] )
				->version( $asset['version'] )
				->footer()
				->enqueue();
		}

		// Vite only emits a CSS file when the entry actually imports styles.
		if ( file_exists( BasePlugin::path( 'build/index.css' ) ) ) {
			Asset::style( 'blicks', BasePlugin::url( 'build/index.css' ) )
				->version( $asset['version'] )
				->enqueue();
		}
	}

	/**
	 * @since 1.0.0
	 * @since 2.0.0 Passes the `menu` list to `blicksAdminSettings` and enqueues the registered admin style.
	 */
	#[Action( 'admin_enqueue_scripts' )]
	public function enqueueAdmin(): void {
		// Matched against the allowlist of our own menu slugs — built-in and registered alike,
		// which is what lets a companion plugin's page get these assets at all. Read-only: it
		// changes no state, so there is nothing for a nonce to protect.
		$page = AdminServiceProvider::currentSlug();
		$views = AdminServiceProvider::views();
		if ( ! isset( $views[ $page ] ) ) {
			return;
		}

		$asset = $this->assetManifest( 'admin' );
		$blockLibrary = $this->assetManifest( 'block-library' );

		Asset::script( 'blicks-block-library', BasePlugin::url( 'build/block-library.js' ) )
			->deps( ...$blockLibrary['dependencies'] )
			->version( $blockLibrary['version'] )
			->footer()
			->enqueue();

		Asset::script( 'blicks-admin', BasePlugin::url( 'build/admin.js' ) )
			->deps( 'blicks-block-library', ...$asset['dependencies'] )
			->version( $asset['version'] )
			->footer()
			->enqueue();

		wp_add_inline_script(
			'blicks-admin',
			'window.blicksAdminSettings = ' . wp_json_encode(
				[
					'buildBaseUrl' => trailingslashit( BasePlugin::url( 'build' ) ),
					'blockBaseUrl' => trailingslashit( BasePlugin::url( 'build/blocks' ) ),
					'cssVariables' => CssVariables::css(),
					'keyframesCss' => Keyframes::css(),
					'version' => defined( 'BLICKS_VERSION' ) ? BLICKS_VERSION : '',
					'view' => $views[ $page ]['view'],
					// A straight view => slug map. `array_flip()` used to do this, which quietly
					// stopped being possible the moment a page became a struct rather than a
					// bare view id — and it is capability-filtered now, so the app never offers
					// a link to a page WordPress would refuse.
					'pageSlugs' => AdminServiceProvider::pageSlugs(),
					// Pages registered by other plugins. The app renders their nav entry from
					// this, and looks up the component a companion script registered at runtime.
					'externalViews' => AdminServiceProvider::externalViews(),
					// Every page this user can open, in menu order and with its group, so the
					// header's tabs and dividers match the WP submenu.
					'menu' => AdminServiceProvider::menu(),
					'adminUrl' => admin_url( 'admin.php' ),
					'docsUrl' => defined( 'BLICKS_DOCS_URI' ) ? BLICKS_DOCS_URI : '',
					// Label and url both, so the app renders whatever the filter left rather
					// than holding its own copy of the list.
					'supportLinks' => array_values( AdminServiceProvider::supportLinks() ),
					'editorUrl' => wp_is_block_theme()
						? admin_url( 'site-editor.php' )
						: admin_url( 'post-new.php?post_type=page' ),
				]
			) . ';',
			'before'
		);

		wp_set_script_translations( 'blicks-admin', 'blicks', BasePlugin::path( 'languages' ) );
		wp_set_script_translations( 'blicks-block-library', 'blicks', BasePlugin::path( 'languages' ) );

		if ( '' !== self::adminStyle() ) {
			wp_enqueue_style( self::ADMIN_STYLE );
		}
	}

	/** The Blicks admin stylesheet's handle. */
	public const ADMIN_STYLE = 'blicks-admin';

	/**
	 * Registers the Blicks admin stylesheet — the tokens, the theme's variables and the admin
	 * kit's classes, all under `.blicks-admin` — and returns its handle, or '' when it is not built.
	 *
	 * Part of the extension API: a companion plugin with an admin page of its own (Blicks Kits)
	 * calls this on that page and lists the handle as a dependency of its stylesheet, then draws
	 * inside a `.blicks-admin` element to look like the rest of Blicks. Safe to call more than once.
	 *
	 * @since 2.0.0
	 */
	public static function adminStyle(): string {
		if ( wp_style_is( self::ADMIN_STYLE, 'registered' ) ) {
			return self::ADMIN_STYLE;
		}
		if ( ! file_exists( BasePlugin::path( 'build/admin.css' ) ) ) {
			return '';
		}

		// Version the stylesheet by its OWN mtime, not the JS bundle hash — a CSS-only rebuild
		// leaves the JS hash unchanged, so reusing it would keep serving a stale cached file.
		$cssMtime = filemtime( BasePlugin::path( 'build/admin.css' ) );
		$cssVersion = $cssMtime ? (string) $cssMtime : ( defined( 'BLICKS_VERSION' ) ? (string) BLICKS_VERSION : '' );

		// theme.json's own variables, first: `--blicks-*` aliases resolve to `--wp--preset--*`,
		// which wp-admin does not define anywhere. Without them every preset-backed token
		// silently falls back to the inherited value — the Design System's type specimens all
		// rendered at the admin's 15px, so eight of the thirteen roles looked identical.
		// Only custom-property declarations, so it cannot restyle admin chrome.
		$themeVariables = wp_get_global_stylesheet( [ 'variables' ] );

		wp_register_style( self::ADMIN_STYLE, BasePlugin::url( 'build/admin.css' ), [], $cssVersion );
		// Same `</style` guard the front-end path applies (StyleServiceProvider::172,182).
		// Nothing here can currently produce one — CssValue::clean() refuses `<` outright —
		// but the two paths carry the same payload and should not diverge.
		wp_add_inline_style(
			self::ADMIN_STYLE,
			Sanitize::styleTagContent( $themeVariables . "\n" . CssVariables::css() . "\n" . Keyframes::css() )
		);

		return self::ADMIN_STYLE;
	}

	private function assetManifest( string $entry ): array {
		$file = BasePlugin::path( "build/{$entry}.asset.php" );
		return file_exists( $file ) ? require $file : [
			'dependencies' => [],
			'version' => '1.0.0',
		];
	}
}
