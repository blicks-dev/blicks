<?php
/**
 * A Steps block's steps, in the state the editor keeps them in.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Ai\Spec;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets each Step's `state` and `status` from its Steps block, as `useStepStates()` in
 * `blocks/steps/index.tsx` does the moment the editor opens the page.
 *
 * A Step's state is not its own: the step before the Steps' `current` one is done, that one is
 * current, the rest upcoming (`stepState()`), and its status line is `statusText()` when the Steps
 * block shows one. Stored any other way, the editor rewrites it on load and a re-save no longer
 * matches. So an agent sets `current` and `status` on the Steps block, and this writes the steps.
 *
 * Pure, except for the translated status words.
 *
 * @since 2.0.0
 */
final class StepStates {

	/**
	 * @since 2.0.0
	 */
	public static function apply( BlockSpec $spec ): BlockSpec {
		if ( $spec->isOpaque() ) {
			return $spec;
		}

		$children = array_map( [ self::class, 'apply' ], $spec->innerBlocks );

		if ( 'blicks/steps' === $spec->name ) {
			$current = is_numeric( $spec->attributes['current'] ?? null ) ? max( 0, (int) round( (float) $spec->attributes['current'] ) ) : 0;
			$showStatus = ! empty( $spec->attributes['status'] );
			$steps = array_values( array_filter( $children, static fn ( BlockSpec $c ): bool => 'blicks/step' === $c->name && ! $c->isOpaque() ) );
			$total = count( $steps );
			$i = 0;

			foreach ( $children as $k => $child ) {
				if ( 'blicks/step' !== $child->name || $child->isOpaque() ) {
					continue;
				}
				$state = self::state( $i, $current );
				$attributes = $child->attributes;
				$attributes['state'] = $state;
				$attributes['status'] = $showStatus ? self::status( $state, $i + 1, $total ) : '';
				$children[ $k ] = new BlockSpec( $child->name, $attributes, $child->blicks, $child->innerBlocks, $child->markup );
				++$i;
			}
		}

		return new BlockSpec( $spec->name, $spec->attributes, $spec->blicks, $children, $spec->markup );
	}

	/**
	 * `stepState()`: done before the current step, current at it, upcoming after; '' with none.
	 *
	 * @since 2.0.0
	 */
	public static function state( int $index, int $current ): string {
		if ( 0 === $current ) {
			return '';
		}
		if ( $index + 1 < $current ) {
			return 'done';
		}

		return $index + 1 === $current ? 'cur' : 'next';
	}

	/**
	 * `statusText()`: the words the status line shows.
	 *
	 * @since 2.0.0
	 */
	public static function status( string $state, int $position, int $total ): string {
		if ( 'done' === $state ) {
			return function_exists( '__' ) ? __( 'Done', 'blicks' ) : 'Done';
		}
		if ( 'next' === $state ) {
			return function_exists( '__' ) ? __( 'Upcoming', 'blicks' ) : 'Upcoming';
		}
		if ( 'cur' !== $state ) {
			return '';
		}
		/* translators: 1: the current step's number, 2: how many steps there are */
		$format = function_exists( '__' ) ? __( 'Step %1$d of %2$d', 'blicks' ) : 'Step %1$d of %2$d';

		return sprintf( $format, $position, $total );
	}
}
