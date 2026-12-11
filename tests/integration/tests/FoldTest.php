<?php
/**
 * The fold at render: an Accordion's items, and a Loop's cards in its Accordion layout, get their
 * group name, the first item opened, the Expand all button and the FAQ data on the page — none of
 * which is in the saved markup.
 *
 * @package Blicks
 */

declare(strict_types=1);

namespace Blicks\Tests\Integration;

use Blicks\Blocks\Fold;
use WP_UnitTestCase;

final class FoldTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Fold::reset();
	}

	public function tear_down(): void {
		Fold::reset();
		parent::tear_down();
	}

	/** An item as the editor saves it: a title with a Heading, a panel with a Text. */
	private static function item( string $question, string $answer, bool $open = false, string $panel = '' ): string {
		return '<!-- wp:blicks/accordion-item ' . ( $open ? '{"open":true}' : '' ) . ' -->'
			. '<details class="bl-accordion-item bl-group--card"' . ( $open ? ' open' : '' ) . '>'
			. '<!-- wp:blicks/accordion-title --><summary class="bl-accordion-title"><span class="bl-accordion-title__icon" aria-hidden="true"></span>'
			. '<!-- wp:blicks/heading {"level":3,"content":"' . $question . '"} --><h3 class="bl-heading">' . $question . '</h3><!-- /wp:blicks/heading -->'
			. '</summary><!-- /wp:blicks/accordion-title -->'
			. '<!-- wp:blicks/accordion-panel --><div class="bl-accordion-panel">'
			. '<!-- wp:blicks/text {"content":"' . $answer . '"} --><p class="bl-text">' . $answer . '</p><!-- /wp:blicks/text -->'
			. $panel
			. '</div><!-- /wp:blicks/accordion-panel -->'
			. '</details><!-- /wp:blicks/accordion-item -->';
	}

	/** @param array<string, mixed> $fold */
	private static function accordion( string $id, array $fold, string $items ): string {
		return '<!-- wp:blicks/accordion ' . wp_json_encode(
			[
				'uniqueId' => $id,
				'fold' => $fold,
			]
		) . ' --><div class="bl-accordion bl-fold">' . $items . '</div><!-- /wp:blicks/accordion -->';
	}

	public function test_saved_settings_alone_add_nothing(): void {
		$html = do_blocks( self::accordion( 'a1', [], self::item( 'One', 'First' ) . self::item( 'Two', 'Second' ) ) );

		$this->assertStringNotContainsString( 'name=', $html );
		$this->assertStringNotContainsString( ' open', $html );
		$this->assertStringNotContainsString( 'bl-fold__all', $html );
		$this->assertStringNotContainsString( 'ld+json', $html );
	}

	public function test_one_at_a_time_names_the_group_first_opens_and_expand_all_loads_its_behaviour(): void {
		$inner = self::accordion( 'b2', [ 'single' => true ], self::item( 'Inner', 'Deep' ) );
		$html = do_blocks( self::accordion( 'a1', [ 'single' => true, 'first' => true, 'all' => true ], self::item( 'One', 'First', false, $inner ) . self::item( 'Two', 'Second' ) ) );

		$this->assertSame( 2, substr_count( $html, 'name="bl-fold-a1"' ), 'both items of the outer group' );
		$this->assertSame( 1, substr_count( $html, 'name="bl-fold-b2"' ), 'the nested Accordion keeps its own group' );
		$details = self::details( $html );
		$this->assertSame( [ 'open' ], array_values( array_intersect( [ 'open' ], $details[0] ) ), 'the first item opens' );
		$this->assertSame( 1, count( array_filter( $details, static fn ( array $attrs ): bool => in_array( 'open', $attrs, true ) ) ), 'only the first' );
		$this->assertMatchesRegularExpression( '/^<div class="bl-accordion bl-fold"><div class="bl-fold__tools"><button type="button" class="bl-fold__all" hidden data-wp-interactive="blicks\/accordion"/', $html );
		$this->assertStringContainsString( '>Expand all<', $html );
		$this->assertStringContainsString( '>Close all<', $html );
		$this->assertContains( 'accordion', \Blicks\Behaviours\Behaviours::used( $html ), 'the button’s directives load the behaviour' );
	}

	public function test_faq_prints_each_title_and_panel_inline_with_its_accordion(): void {
		$html = do_blocks( self::accordion( 'a1', [ 'faq' => true ], self::item( 'Can I travel solo?', 'Yes. Around half come alone &amp; enjoy it.' ) . self::item( 'How fit?', 'Each trip shows a level.' ) ) );
		$other = do_blocks( self::accordion( 'a2', [], self::item( 'Not asked', 'Not in the data' ) ) );

		$this->assertSame( [ 'Can I travel solo?', 'How fit?' ], self::faqNames( $html ) );
		$this->assertStringContainsString( '"text":"Yes. Around half come alone & enjoy it."', $html );
		$this->assertMatchesRegularExpression( '/<\/div><script type="application\/ld\+json">\{"@context":"https:\/\/schema.org","@type":"FAQPage".*<\/script>$/', $html, 'inline, at the end of its own Accordion' );
		$this->assertStringNotContainsString( 'ld+json', $other, 'an Accordion that did not ask adds nothing' );
		$this->assertNull( Fold::faqData( 'a1' ), 'printed once' );
	}

	public function test_faq_data_goes_with_a_hidden_accordion_or_ancestor(): void {
		$hidden = '<!-- wp:group {"metadata":{"blockVisibility":false}} --><div class="wp-block-group">'
			. self::accordion( 'h1', [ 'faq' => true ], self::item( 'Hidden question', 'Members only answer' ) )
			. '</div><!-- /wp:group -->';
		$html = do_blocks( self::accordion( 'v1', [ 'faq' => true ], self::item( 'Visible question', 'Open answer' ) ) . $hidden );

		$this->assertSame( [ 'Visible question' ], self::faqNames( $html ) );
		$this->assertStringNotContainsString( 'Members only', $html );

		// A filter that hides the Accordion itself, as a membership plugin would.
		$hide = static fn ( string $content, array $block ): string => 'blicks/accordion' === $block['blockName'] && 'h2' === ( $block['attrs']['uniqueId'] ?? '' ) ? '' : $content;
		add_filter( 'render_block', $hide, 10, 2 );
		$html = do_blocks( self::accordion( 'h2', [ 'faq' => true ], self::item( 'Gated question', 'Gated answer' ) ) );
		remove_filter( 'render_block', $hide, 10 );

		$this->assertSame( '', trim( $html ) );
		$this->assertNull( Fold::faqData( 'h2' ) );
	}

	public function test_a_repeated_accordion_gets_its_own_group_from_its_second_render(): void {
		$block = self::accordion( 'r1', [ 'single' => true ], self::item( 'One', 'First' ) . self::item( 'Two', 'Second' ) );
		$html = do_blocks( $block . $block );

		$this->assertSame( 2, substr_count( $html, 'name="bl-fold-r1"' ), 'the first render keeps the plain name' );
		$this->assertSame( 2, substr_count( $html, 'name="bl-fold-r1-2"' ), 'the second render gets its own group' );
	}

	/** @return list<string> The question names in every FAQPage script of some markup, in order. */
	private static function faqNames( string $html ): array {
		preg_match_all( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $m );

		return array_merge( ...array_map( static fn ( string $json ): array => array_column( json_decode( $json, true )['mainEntity'], 'name' ), $m[1] ?: [] ) );
	}

	/**
	 * The attribute names of every `<details>` in some markup, in order.
	 *
	 * @return list<list<string>>
	 */
	private static function details( string $html ): array {
		$found = [];
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'details' ) ) {
			$found[] = (array) $tags->get_attribute_names_with_prefix( '' );
		}

		return $found;
	}

	private static function loop( array $attrs, string $card ): string {
		return '<!-- wp:blicks/loop ' . wp_json_encode(
			$attrs + [
				'uniqueId' => 'l1',
				'source' => 'json',
				'data' => wp_json_encode(
					[
						[ 'title' => 'Arrive in Kathmandu', 'body' => 'We meet you at the airport.' ],
						[ 'title' => 'Ghorepani', 'body' => 'Stone steps through the forest.' ],
					]
				),
			]
		) . ' -->' . $card . '<!-- /wp:blicks/loop -->';
	}

	private static function bound( string $block, string $key, string $tag, string $class ): string {
		$attrs = '{"content":"x","metadata":{"bindings":{"content":{"source":"blicks/item","args":{"key":"' . $key . '"}}}}}';

		return "<!-- wp:blicks/{$block} {$attrs} --><{$tag} class=\"{$class}\">x</{$tag}><!-- /wp:blicks/{$block} -->";
	}

	public function test_the_loops_accordion_layout_makes_each_card_an_item(): void {
		$card = '<!-- wp:blicks/accordion-title --><summary class="bl-accordion-title"><span class="bl-accordion-title__icon" aria-hidden="true"></span>'
			. self::bound( 'heading', 'title', 'h3', 'bl-heading' )
			. '</summary><!-- /wp:blicks/accordion-title -->'
			. '<!-- wp:blicks/accordion-panel --><div class="bl-accordion-panel">' . self::bound( 'text', 'body', 'p', 'bl-text' ) . '</div><!-- /wp:blicks/accordion-panel -->';
		$html = do_blocks( self::loop( [ 'layout' => 'accordion', 'fold' => [ 'kind' => 'cards', 'single' => true, 'first' => true, 'all' => true, 'faq' => true ] ], $card ) );

		$this->assertStringContainsString( 'bl-loop--accordion bl-fold bl-fold--cards bl-fold--icon-chevron bl-fold--side-end', $html );
		$details = self::details( $html );
		$this->assertCount( 2, $details );
		$this->assertSame( [ [ 'class', 'name', 'open' ], [ 'class', 'name' ] ], array_map( static fn ( array $a ): array => array_values( array_intersect( [ 'class', 'name', 'open' ], $a ) ), array_map( static function ( array $a ): array {
			sort( $a );
			return $a;
		}, $details ) ) );
		$this->assertSame( 2, substr_count( $html, 'name="bl-fold-l1"' ) );
		$this->assertStringContainsString( 'class="bl-fold__all"', $html );
		$this->assertSame( [ 'Arrive in Kathmandu', 'Ghorepani' ], self::faqNames( $html ) );
	}

	public function test_a_card_with_no_title_stays_a_plain_card(): void {
		$html = do_blocks( self::loop( [ 'layout' => 'accordion' ], self::bound( 'heading', 'title', 'h3', 'bl-heading' ) ) );

		$this->assertStringNotContainsString( '<details', $html );
		$this->assertStringContainsString( 'Arrive in Kathmandu', $html );
	}
}
