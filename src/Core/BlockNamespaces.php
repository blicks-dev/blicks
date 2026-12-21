<?php
/**
 * The block namespaces the AI layer treats as Blicks blocks.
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
 * Which block names belong to the Blicks family: `blicks/*`, plus the namespaces companion
 * plugins add through `blicks_block_namespaces` (Blicks Kits' `blicks-kits/*`).
 *
 * A family block is one the AI and spec layer reads and writes as a spec — attributes, a style
 * tree and inner blocks — rather than as opaque markup. It does not decide who gets the style
 * engine ({@see BlockSupport::usesBlicks()} asks what a block declares), and it does not make a
 * block one of this plugin's own.
 *
 * @since 2.1.0
 */
final class BlockNamespaces {

	/**
	 * The namespaces, for the life of the request.
	 *
	 * @var list<string>|null
	 */
	private static ?array $all = null;

	/**
	 * Every family namespace, `blicks` first.
	 *
	 * @since 2.1.0
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		if ( null !== self::$all ) {
			return self::$all;
		}

		/**
		 * Block namespaces Blicks' AI and spec layer treats as its own family, beside `blicks`.
		 *
		 * A companion whose blocks are built on Blicks (`defineBlock`, `supports.blicks`) adds its
		 * namespace here so MCP tools can list, read and write those blocks. Each name must look
		 * like a block namespace (`[a-z][a-z0-9-]*`); anything else is ignored, as is `core`.
		 * `blicks` is always included and cannot be removed.
		 *
		 * @since 2.1.0
		 *
		 * @param list<string> $namespaces Namespaces besides `blicks`. Empty by default.
		 */
		$filtered = apply_filters( 'blicks_block_namespaces', [] );
		$namespaces = [ 'blicks' ];

		foreach ( is_array( $filtered ) ? $filtered : [] as $namespace ) {
			if ( is_string( $namespace ) && 'core' !== $namespace && 1 === preg_match( '/^[a-z][a-z0-9-]*$/', $namespace ) ) {
				$namespaces[] = $namespace;
			}
		}

		self::$all = array_values( array_unique( $namespaces ) );

		return self::$all;
	}

	/**
	 * Is this block name in a family namespace? `blicks/box`, `blicks-kits/trip-info`.
	 *
	 * @since 2.1.0
	 */
	public static function isFamily( string $blockName ): bool {
		$slash = strpos( $blockName, '/' );

		return false !== $slash && in_array( substr( $blockName, 0, $slash ), self::all(), true );
	}

	/**
	 * Forget the namespaces. For tests.
	 *
	 * @since 2.1.0
	 */
	public static function reset(): void {
		self::$all = null;
	}
}
