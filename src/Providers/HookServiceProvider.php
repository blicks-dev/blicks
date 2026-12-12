<?php
/**
 * Registers the plugin's general WordPress hooks.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\FullWidth;
use Blicks\Core\Plugin as BasePlugin;
use Blicks\Core\ServiceProvider;
use Blicks\Core\Attributes\Action;
use Blicks\Core\Attributes\Filter;

/**
 * Registers the plugin's general-purpose WordPress hooks.
 *
 * @since 1.0.0
 * @since 2.1.0 Registers the "Blicks full width" page template ({@see FullWidth}).
 */
final class HookServiceProvider extends ServiceProvider {

	#[Action( 'init' )]
	public function onInit(): void {
		// Plugin initialisation logic goes here.
	}

	/**
	 * @since 2.1.0
	 *
	 * @param array<string, string> $templates
	 * @return array<string, string>
	 */
	#[Filter( 'theme_page_templates' )]
	public function pageTemplates( array $templates ): array {
		return FullWidth::addTemplate( $templates );
	}

	/**
	 * @since 2.1.0
	 */
	#[Filter( 'template_include', 20 )]
	public function fullWidthTemplate( string $template ): string {
		return FullWidth::include( $template );
	}

	/**
	 * @since 2.1.0
	 *
	 * @param mixed $value
	 * @param mixed $id
	 * @param mixed $key
	 * @return mixed
	 */
	#[Filter( 'get_post_metadata', 10, 3 )]
	public function fullWidthThemeMeta( $value, $id, $key ) {
		return FullWidth::themeMeta( $value, (int) $id, (string) $key );
	}

	/**
	 * @since 2.1.0
	 */
	#[Action( 'wp' )]
	public function fullWidthThemeMods(): void {
		FullWidth::applyMods();
	}

	/**
	 * @since 2.1.0
	 *
	 * @param list<string> $classes
	 * @return list<string>
	 */
	#[Filter( 'body_class' )]
	public function fullWidthBodyClass( array $classes ): array {
		if ( FullWidth::isCurrent() ) {
			$classes[] = 'blicks-full-width';
		}

		return $classes;
	}

	/**
	 * The wrapper's styles: {@see FullWidth::css()}.
	 *
	 * @since 2.1.0
	 */
	#[Action( 'wp_enqueue_scripts' )]
	public function fullWidthStyle(): void {
		if ( ! FullWidth::isCurrent() ) {
			return;
		}

		wp_register_style( 'blicks-full-width', false, [], BasePlugin::version() );
		wp_enqueue_style( 'blicks-full-width' );
		wp_add_inline_style( 'blicks-full-width', FullWidth::css() );
	}
}
