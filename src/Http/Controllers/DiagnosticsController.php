<?php
/**
 * REST controller for the admin diagnostics run.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Http\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Blicks\Core\Plugin as BasePlugin;
use Blicks\Plugin;
use Blicks\Settings\AdminSettings;
use WP_Block_Type_Registry;
use WP_REST_Response;

/**
 * The "Run diagnostics" action on the admin Overview. Every check is a real measurement of
 * this install — nothing here is decorative, and a check that cannot be measured is reported
 * as such rather than passed.
 */
final class DiagnosticsController {

	public static function run(): WP_REST_Response {
		$checks = [
			self::buildAssets(),
			self::blockRegistration(),
			self::themeJson(),
			self::globalStyles(),
			self::phpVersion(),
			self::wpVersion(),
		];

		return new WP_REST_Response(
			[
				'ranAt' => gmdate( DATE_ATOM ),
				'checks' => $checks,
				'summary' => [
					'pass' => self::countBy( $checks, 'pass' ),
					'warn' => self::countBy( $checks, 'warn' ),
					'fail' => self::countBy( $checks, 'fail' ),
				],
			],
			200
		);
	}

	/** @return array{id:string,label:string,detail:string,status:string} */
	private static function buildAssets(): array {
		// `build/index.js` is deliberately absent: the front-end entry is CSS-only, so the
		// build emits no chunk for it. The editor bundle is what every block depends on.
		$required = [ 'build/admin.js', 'build/editor.js', 'build/runtime.css', 'build/blocks' ];
		$missing = array_values(
			array_filter(
				$required,
				static fn ( string $rel ): bool => ! file_exists( BasePlugin::path( $rel ) )
			)
		);

		return self::check(
			'build-assets',
			__( 'Build assets', 'blicks' ),
			[] === $missing
				? __( 'Editor, front-end, and block bundles are present.', 'blicks' )
				: sprintf(
					/* translators: %s: comma-separated list of missing build paths. */
					__( 'Missing: %s. Run the plugin build.', 'blicks' ),
					implode( ', ', $missing )
				),
			[] === $missing ? 'pass' : 'fail'
		);
	}

	/** @return array{id:string,label:string,detail:string,status:string} */
	private static function blockRegistration(): array {
		$built = self::builtBlockCount();
		$registered = self::registeredBlockCount();

		if ( 0 === $built ) {
			return self::check(
				'blocks',
				__( 'Block registration', 'blicks' ),
				__( 'No built blocks found in build/blocks.', 'blicks' ),
				'fail'
			);
		}

		return self::check(
			'blocks',
			__( 'Block registration', 'blicks' ),
			sprintf(
				/* translators: 1: registered block count, 2: built block count. */
				__( '%1$d of %2$d built blocks are registered.', 'blicks' ),
				$registered,
				$built
			),
			$registered >= $built ? 'pass' : 'warn'
		);
	}

	/**
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string,detail:string,status:string}
	 */
	private static function themeJson(): array {
		$hasThemeJson = AdminSettings::themeJsonSupported();
		$isBlockTheme = wp_is_block_theme();

		if ( ! $hasThemeJson ) {
			return self::check(
				'theme-json',
				'theme.json',
				__( 'The active theme has no theme.json — Blicks falls back to its own token defaults.', 'blicks' ),
				'warn'
			);
		}

		return self::check(
			'theme-json',
			'theme.json',
			$isBlockTheme
				? __( 'Block theme with theme.json — tokens project from the theme.', 'blicks' )
				: __( 'theme.json found in a classic theme — tokens project, site editing does not.', 'blicks' ),
			$isBlockTheme ? 'pass' : 'warn'
		);
	}

	/**
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string,detail:string,status:string}
	 */
	private static function globalStyles(): array {
		$postId = (int) \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		if ( $postId <= 0 ) {
			return self::check(
				'global-styles',
				__( 'Global Styles', 'blicks' ),
				__( 'No user Global Styles record yet — one is created on the first token save.', 'blicks' ),
				'warn'
			);
		}

		$canEdit = current_user_can( 'edit_theme_options' );

		return self::check(
			'global-styles',
			__( 'Global Styles', 'blicks' ),
			$canEdit
				? __( 'User Global Styles record is present and writable.', 'blicks' )
				: __( 'User Global Styles record is present but this account cannot edit it.', 'blicks' ),
			$canEdit ? 'pass' : 'warn'
		);
	}

	/**
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string,detail:string,status:string}
	 */
	private static function phpVersion(): array {
		$ok = version_compare( PHP_VERSION, Plugin::MIN_PHP, '>=' );

		return self::check(
			'php',
			__( 'PHP version', 'blicks' ),
			sprintf(
				/* translators: 1: running PHP version, 2: minimum required PHP version. */
				__( 'Running %1$s (minimum %2$s).', 'blicks' ),
				PHP_VERSION,
				Plugin::MIN_PHP
			),
			$ok ? 'pass' : 'fail'
		);
	}

	/**
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string,detail:string,status:string}
	 */
	private static function wpVersion(): array {
		$version = (string) get_bloginfo( 'version' );
		$ok = version_compare( $version, Plugin::MIN_WP, '>=' );

		return self::check(
			'wordpress', // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- machine-readable check id, not prose; renaming it changes the REST payload.
			__( 'WordPress version', 'blicks' ),
			sprintf(
				/* translators: 1: running WordPress version, 2: minimum required version. */
				__( 'Running %1$s (minimum %2$s).', 'blicks' ),
				$version,
				Plugin::MIN_WP
			),
			$ok ? 'pass' : 'fail'
		);
	}

	private static function builtBlockCount(): int {
		$dir = BasePlugin::path( 'build/blocks' );
		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		$count = 0;
		foreach ( new \DirectoryIterator( $dir ) as $item ) {
			if ( $item->isDir() && ! $item->isDot() && is_file( $item->getPathname() . '/block.json' ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * @since 1.0.0
	 */
	private static function registeredBlockCount(): int {
		$names = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );

		return count( array_filter( $names, static fn ( string $name ): bool => str_starts_with( $name, 'blicks/' ) ) );
	}

	/** @return array{id:string,label:string,detail:string,status:string} */
	private static function check( string $id, string $label, string $detail, string $status ): array {
		return [
			'id' => $id,
			'label' => $label,
			'detail' => $detail,
			'status' => $status,
		];
	}

	/** @param list<array{status:string}> $checks */
	private static function countBy( array $checks, string $status ): int {
		return count( array_filter( $checks, static fn ( array $check ): bool => $check['status'] === $status ) );
	}
}
