<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Core;

use Blicks\Core\FullWidth;
use PHPUnit\Framework\TestCase;

/**
 * The "Blicks full width" page template, and the classic themes whose sidebar setting a page on it
 * reads as "no sidebar".
 */
final class FullWidthTest extends TestCase
{
    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    private function clean(): void
    {
        blicks_test_reset_filters();
        FullWidth::reset();
        unset(
            $GLOBALS['blicks_test_block_theme'],
            $GLOBALS['blicks_test_stylesheet'],
            $GLOBALS['blicks_test_template'],
            $GLOBALS['blicks_test_post_meta'],
            $GLOBALS['blicks_test_is_admin'],
        );
    }

    private function onTemplate(int $id): void
    {
        $GLOBALS['blicks_test_post_meta'][$id]['_wp_page_template'] = FullWidth::TEMPLATE;
    }

    public function test_the_template_is_offered_on_classic_themes_only(): void
    {
        $templates = FullWidth::addTemplate(['templates/about.php' => 'About']);
        $this->assertSame(['templates/about.php' => 'About', 'blicks-full-width' => 'Blicks full width'], $templates);

        $GLOBALS['blicks_test_block_theme'] = true;
        $this->assertSame(['templates/about.php' => 'About'], FullWidth::addTemplate(['templates/about.php' => 'About']));
        $this->assertFalse(FullWidth::available());
    }

    public function test_reports_the_template_a_post_uses(): void
    {
        $this->onTemplate(1);
        $GLOBALS['blicks_test_post_meta'][2]['_wp_page_template'] = 'default';
        $GLOBALS['blicks_test_post_meta'][3]['_wp_page_template'] = 'templates/about.php';

        $this->assertSame('full-width', FullWidth::of(1));
        $this->assertSame('theme', FullWidth::of(2));
        $this->assertSame('templates/about.php', FullWidth::of(3));
        $this->assertSame('theme', FullWidth::of(4));
        $this->assertTrue(FullWidth::uses(1));
        $this->assertFalse(FullWidth::uses(2));
        $this->assertFalse(FullWidth::uses(0));
    }

    public function test_travel_monster_reads_no_sidebar_on_a_page_on_the_template(): void
    {
        $GLOBALS['blicks_test_stylesheet'] = 'travel-monster';
        $this->onTemplate(7);

        $this->assertSame(['no-sidebar'], FullWidth::themeMeta(null, 7, '_travel_monster_sidebar_layout'));
        // Not on the template, another key, or another filter already answered: untouched.
        $this->assertNull(FullWidth::themeMeta(null, 8, '_travel_monster_sidebar_layout'));
        $this->assertNull(FullWidth::themeMeta(null, 7, '_thumbnail_id'));
        $this->assertNull(FullWidth::themeMeta(null, 7, ''));
        $this->assertSame(['left-sidebar'], FullWidth::themeMeta(['left-sidebar'], 7, '_travel_monster_sidebar_layout'));
    }

    public function test_the_theme_meta_box_still_sees_the_stored_value(): void
    {
        $GLOBALS['blicks_test_stylesheet'] = 'travel-monster';
        $GLOBALS['blicks_test_is_admin'] = true;
        $this->onTemplate(7);

        $this->assertNull(FullWidth::themeMeta(null, 7, '_travel_monster_sidebar_layout'));
    }

    public function test_a_child_theme_matches_its_parent(): void
    {
        $GLOBALS['blicks_test_stylesheet'] = 'travel-monster-child';
        $GLOBALS['blicks_test_template'] = 'travel-monster';

        $this->assertSame(
            ['key' => '_travel_monster_sidebar_layout', 'value' => 'no-sidebar', 'mods' => ['page_layout' => 'full_width_stretched']],
            FullWidth::compat()
        );
    }

    public function test_an_unknown_theme_is_left_alone(): void
    {
        $GLOBALS['blicks_test_stylesheet'] = 'astra';
        $this->onTemplate(7);

        $this->assertNull(FullWidth::compat());
        $this->assertNull(FullWidth::themeMeta(null, 7, '_travel_monster_sidebar_layout'));
    }

    public function test_the_filter_adds_a_theme_and_bad_entries_are_ignored(): void
    {
        blicks_test_add_filter('blicks_full_width_theme_compat', static fn (array $themes): array => $themes + [
            'astra' => ['key' => 'site-sidebar-layout', 'value' => 'no-sidebar'],
            'kadence' => ['key' => '', 'value' => 'none'],
        ]);
        $GLOBALS['blicks_test_stylesheet'] = 'astra';
        $this->onTemplate(7);

        $this->assertSame(['no-sidebar'], FullWidth::themeMeta(null, 7, 'site-sidebar-layout'));
        $this->assertSame([], FullWidth::compat()['mods']);

        FullWidth::reset();
        $GLOBALS['blicks_test_stylesheet'] = 'kadence';
        $this->assertNull(FullWidth::compat());
    }

    public function test_text_takes_the_design_system_and_its_section_not_the_theme(): void
    {
        $css = FullWidth::css();

        $this->assertStringContainsString('color:var(--blicks-color-foreground,inherit)', $css);
        // A heading with no colour of its own inherits; one with a colour (any state) keeps it.
        $this->assertStringContainsString('.bl-full-width .bl-heading:not([class*="bl-tx"]){color:inherit}', $css);
    }

    public function test_blocks_without_a_width_of_their_own_sit_at_the_content_width(): void
    {
        $css = FullWidth::css();

        $this->assertStringContainsString('.bl-full-width{--bl-content-width:var(--blicks-content-size,var(--wp--style--global--content-size,1200px));', $css);
        $this->assertStringContainsString('max-width:var(--bl-content-width);margin-inline:auto', $css);
        // Full-width blocks, and blocks that set a width, max-width or margin, keep their own.
        foreach (['.alignfull', '.bl-w,', '.bl-maw,', '.bl-mar,', '[class*="bl-w--"]', '[class*="bl-maw--"]', '[class*="bl-mar--"]'] as $own) {
            $this->assertStringContainsString($own, $css);
        }
    }
}
