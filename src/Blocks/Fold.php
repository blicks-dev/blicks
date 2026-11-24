<?php
/**
 * The fold at render: what an Accordion and a Loop in its Accordion layout add to their saved
 * markup on the page.
 *
 * @package Blicks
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
 *    open one when another opens ({@see self::item()});
 *  - the first item opened, and the Expand all button with the `accordion` behaviour's
 *    directives, which load the behaviour on this page only ({@see self::wrapper()});
 *  - FAQPage data for search engines, gathered from each item's title and panel as they render
 *    and printed once in the footer ({@see self::collect()}, {@see self::faqData()}).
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

	/** @var list<array{q: string, a: string}> The page's questions and answers, in order. */
	private static array $faq = [];

	/**
	 * A stored fold, every key checked and defaulted.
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

	/** The `<details name>` a group's items share: from the Accordion's or the Loop's unique id. */
	public static function group( string $id ): string {
		return 'bl-fold-' . sanitize_key( $id );
	}

	/**
	 * One rendered item (`<details class="bl-accordion-item">…`): its group name, when one at a
	 * time, and its title and panel noted for the FAQ data.
	 *
	 * @param array<string, mixed> $fold A cleaned fold.
	 */
	public static function item( string $html, array $fold, string $id ): string {
		if ( $fold['faq'] ) {
			self::collect( $html );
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
	 * The rendered wrapper: the first item opened, and the Expand all button at its top.
	 *
	 * @param array<string, mixed> $fold A cleaned fold.
	 */
	public static function wrapper( string $html, array $fold ): string {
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

		return $html;
	}

	/**
	 * The Expand all button. Hidden until the behaviour starts, since it does nothing without it.
	 * Its words are the site's language, so they are written here rather than saved.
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
	 */
	public static function collect( string $item ): void {
		$start = stripos( $item, '<summary' );
		$end = false === $start ? false : stripos( $item, '</summary>', $start );
		if ( false === $start || false === $end ) {
			return;
		}

		$question = self::words( substr( $item, $start, $end - $start ) );
		$answer = self::words( substr( $item, $end + 10 ) );
		if ( '' !== $question && '' !== $answer ) {
			self::$faq[] = [
				'q' => $question,
				'a' => $answer,
			];
		}
	}

	/**
	 * The page's FAQPage data, or null when no Accordion asked for it.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function faqData(): ?array {
		if ( [] === self::$faq ) {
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
				self::$faq
			),
		];
	}

	/** Prints the page's FAQPage data, once, and forgets it. */
	public static function printFaq(): void {
		$data = self::faqData();
		self::reset();
		if ( null !== $data ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, `<` escaped by JSON_HEX_TAG.
		}
	}

	/** Forgets the page's questions: for tests, and after they are printed. */
	public static function reset(): void {
		self::$faq = [];
	}

	/** The visible words of some markup, on one line. */
	private static function words( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
