<?php
/**
 * The fold at render: what an Accordion and a Loop in its Accordion layout add to their saved
 * markup on the page.
 *
 * @package Blicks
 * @since 2.0.0
 */

declare(strict_types=1);

namespace Blicks\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saved items hold only their own settings, so a change on the Accordion never invalidates them.
 * The page gets the rest here, mirrored by `resources/blocks/shared/fold.ts`:
 *
 *  - one at a time: every item of a group shares a `<details name>`, and the browser closes the
 *    open one when another opens ({@see self::item()}). A block rendered more than once on a page
 *    (a synced pattern used twice, an Accordion inside each card of a Loop) gets its own group
 *    from the second render on ({@see self::wrapper()});
 *  - the first item opened, and the Expand all button with the `accordion` behaviour's
 *    directives, which load the behaviour on this page only ({@see self::wrapper()});
 *  - FAQPage data for search engines, gathered from each item's title and panel as they render
 *    and printed inline at the end of the Accordion or Loop that holds them, so whatever removes
 *    that block (or an ancestor: block visibility, a membership filter) removes its data too
 *    ({@see self::collect()}, {@see self::faqData()}).
 *
 * @since 2.0.0
 */
final class Fold {

	/** The behaviour the Expand all button runs (`resources/behaviours/accordion.ts`). */
	public const BEHAVIOUR = 'accordion';

	/** @var array{kind: string, icon: string, side: string, gap: string, single: bool, first: bool, all: bool, faq: bool} */
	public const DEFAULTS = [
		'kind' => 'lines',
		'icon' => 'chevron',
		'side' => 'end',
		'gap' => '',
		'single' => false,
		'first' => false,
		'all' => false,
		'faq' => false,
	];

	private const CHOICES = [
		'kind' => [ 'lines', 'cards', 'plain' ],
		'icon' => [ 'chevron', 'plus', 'none' ],
		'side' => [ 'end', 'start' ],
		'gap' => [ '', 'small', 'medium', 'large' ],
	];

	/** @var array<string, list<array{q: string, a: string}>> Questions and answers waiting for their wrapper, by group id. */
	private static array $faq = [];

	/** @var array<string, int> How many times each group id has rendered on this page. */
	private static array $renders = [];

	/**
	 * A stored fold, every key checked and defaulted.
	 *
	 * @since 2.0.0
	 *
	 * @return array{kind: string, icon: string, side: string, gap: string, single: bool, first: bool, all: bool, faq: bool}
	 */
	public static function clean( mixed $value ): array {
		$value = is_array( $value ) ? $value : [];
		$fold = self::DEFAULTS;
		foreach ( self::CHOICES as $key => $choices ) {
			if ( in_array( $value[ $key ] ?? null, $choices, true ) ) {
				$fold[ $key ] = $value[ $key ];
			}
		}
		foreach ( [ 'single', 'first', 'all', 'faq' ] as $key ) {
			$fold[ $key ] = true === ( $value[ $key ] ?? null );
		}

		return $fold;
	}

	/**
	 * The wrapper's classes, as `foldClasses()` saves them.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $fold A cleaned fold.
	 * @return list<string>
	 */
	public static function classes( array $fold ): array {
		$classes = [ 'bl-fold', 'bl-fold--' . $fold['kind'], 'bl-fold--icon-' . $fold['icon'], 'bl-fold--side-' . $fold['side'] ];
		if ( '' !== $fold['gap'] ) {
			$classes[] = 'bl-fold--gap-' . $fold['gap'];
		}

		return $classes;
	}

	/**
	 * The `<details name>` a group's items share: from the Accordion's or the Loop's unique id.
	 *
	 * @since 2.0.0
	 */
	public static function group( string $id ): string {
		return 'bl-fold-' . sanitize_key( $id );
	}

	/**
	 * One rendered item (`<details class="bl-accordion-item">…`): its group name, when one at a
	 * time, and its title and panel noted for the FAQ data.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $fold A cleaned fold.
	 */
	public static function item( string $html, array $fold, string $id ): string {
		if ( $fold['faq'] ) {
			self::collect( $html, $id );
		}
		if ( ! $fold['single'] || '' === $id ) {
			return $html;
		}

		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( 'details' ) && $tags->has_class( 'bl-accordion-item' ) ) {
			$tags->set_attribute( 'name', self::group( $id ) );
		}

		return $tags->get_updated_html();
	}

	/**
	 * The rendered wrapper: its own group name when this id rendered before, the first item opened,
	 * the Expand all button at its top, and its FAQ data at its end.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $fold A cleaned fold.
	 */
	public static function wrapper( string $html, array $fold, string $id = '' ): string {
		// Hidden before it reached here (block visibility, a membership filter): its data goes too.
		if ( '' === trim( $html ) ) {
			unset( self::$faq[ $id ] );

			return $html;
		}

		if ( $fold['single'] && '' !== $id ) {
			self::$renders[ $id ] = ( self::$renders[ $id ] ?? 0 ) + 1;
			$render = self::$renders[ $id ];
			if ( $render > 1 ) {
				// Only this group's own name: a nested Accordion keeps the name its wrapper gave it.
				$tags = new \WP_HTML_Tag_Processor( $html );
				while ( $tags->next_tag( 'details' ) ) {
					if ( self::group( $id ) === $tags->get_attribute( 'name' ) ) {
						$tags->set_attribute( 'name', self::group( $id ) . '-' . $render );
					}
				}
				$html = $tags->get_updated_html();
			}
		}

		if ( $fold['first'] ) {
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag( 'details' ) ) {
				if ( $tags->has_class( 'bl-accordion-item' ) ) {
					$tags->set_attribute( 'open', true );
					break;
				}
			}
			$html = $tags->get_updated_html();
		}

		if ( $fold['all'] ) {
			$html = (string) preg_replace( '/^(\s*<[a-z][^>]*>)/i', '$1' . self::button(), $html, 1 );
		}

		if ( $fold['faq'] ) {
			$html .= self::faqScript( $id );
		}

		return $html;
	}

	/**
	 * The Expand all button. Hidden until the behaviour starts, since it does nothing without it.
	 * Its words are the site's language, so they are written here rather than saved.
	 *
	 * @since 2.0.0
	 */
	public static function button(): string {
		return sprintf(
			'<div class="bl-fold__tools"><button type="button" class="bl-fold__all" hidden data-wp-interactive="blicks/%1$s" data-wp-init="callbacks.show" data-wp-on--click="actions.toggle" aria-pressed="false"><span class="bl-fold__all-open">%2$s</span><span class="bl-fold__all-close">%3$s</span></button></div>',
			self::BEHAVIOUR,
			esc_html__( 'Expand all', 'blicks' ),
			esc_html__( 'Close all', 'blicks' )
		);
	}

	/**
	 * Notes an item's question (its `<summary>`'s words) and answer (the words after it).
	 *
	 * @since 2.0.0
	 */
	public static function collect( string $item, string $id = '' ): void {
		$start = stripos( $item, '<summary' );
		$end = false === $start ? false : stripos( $item, '</summary>', $start );
		if ( false === $start || false === $end ) {
			return;
		}

		$question = self::words( substr( $item, $start, $end - $start ) );
		$answer = self::words( substr( $item, $end + 10 ) );
		if ( '' !== $question && '' !== $answer ) {
			self::$faq[ $id ][] = [
				'q' => $question,
				'a' => $answer,
			];
		}
	}

	/**
	 * The FAQPage data a group gathered and has not printed yet, or null when it has none.
	 *
	 * @since 2.0.0
	 *
	 * @return array<string, mixed>|null
	 */
	public static function faqData( string $id = '' ): ?array {
		$faq = self::$faq[ $id ] ?? [];
		if ( [] === $faq ) {
			return null;
		}

		return [
			'@context' => 'https://schema.org',
			'@type' => 'FAQPage',
			'mainEntity' => array_map(
				static fn ( array $qa ): array => [
					'@type' => 'Question',
					'name' => $qa['q'],
					'acceptedAnswer' => [
						'@type' => 'Answer',
						'text' => $qa['a'],
					],
				],
				$faq
			),
		];
	}

	/**
	 * A group's FAQPage data as a script, once, then forgotten; empty when it has none.
	 *
	 * @since 2.0.0
	 */
	public static function faqScript( string $id ): string {
		$data = self::faqData( $id );
		unset( self::$faq[ $id ] );

		return null === $data ? '' : '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
	}

	/**
	 * Forgets the page's questions and render counts: for tests.
	 *
	 * @since 2.0.0
	 */
	public static function reset(): void {
		self::$faq = [];
		self::$renders = [];
	}

	/**
	 * The visible words of some markup, on one line.
	 *
	 * @since 2.0.0
	 */
	private static function words( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
