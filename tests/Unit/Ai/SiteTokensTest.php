<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Ai;

use Blicks\Ai\Spec\BlockSpec;
use Blicks\Ai\Spec\SiteTokens;
use PHPUnit\Framework\TestCase;

/**
 * A theme's own slugs are written as their variables, the way the inspector stores a pick; the
 * engine's own slugs, literals and shadows are left alone.
 */
final class SiteTokensTest extends TestCase
{
    /** Twenty Twenty-Five's scales: font sizes by name, spacing by number, palette extras. */
    private const SITE = [
        'fontSize' => ['small', 'medium', 'large'],
        'spacing' => [20, 30, 50],
        'color' => ['primary', 'accent', 'contrast'],
        'shadow' => ['natural'],
    ];

    /** @param array<string, mixed> $blicks */
    private function blicks(array $blicks, string $name = 'blicks/text'): array
    {
        return SiteTokens::apply(BlockSpec::fromArray(['name' => $name, 'blicks' => $blicks]), self::SITE)->blicks;
    }

    public function test_a_theme_font_size_becomes_its_variable(): void
    {
        $out = $this->blicks(['typography.fontSize' => ['default' => ['base' => 'small', 'mobile' => 'medium']]]);

        $this->assertSame(
            ['default' => ['base' => 'var(--blicks-fontSize-small)', 'mobile' => 'var(--blicks-fontSize-medium)']],
            $out['typography.fontSize']
        );
    }

    public function test_numeric_theme_spacing_in_a_sides_value_becomes_its_variable(): void
    {
        $out = $this->blicks(['spacing.padding' => ['default' => ['base' => ['top' => '50', 'bottom' => '12px']]]], 'blicks/box');

        $this->assertSame(['top' => 'var(--blicks-spacing-50)', 'bottom' => '12px'], $out['spacing.padding']['default']['base']);
    }

    public function test_engine_slugs_literals_and_shadows_are_left_alone(): void
    {
        $out = $this->blicks([
            'typography.fontSize' => ['default' => ['base' => 'sm']],
            'colors.text' => ['default' => ['base' => 'accent'], 'hover' => ['base' => 'contrast']],
            'typography.lineHeight' => ['default' => ['base' => '1.5']],
        ]);

        $this->assertSame('sm', $out['typography.fontSize']['default']['base']);
        $this->assertSame('accent', $out['colors.text']['default']['base']);
        $this->assertSame('var(--blicks-color-contrast)', $out['colors.text']['hover']['base']);
        $this->assertSame('1.5', $out['typography.lineHeight']['default']['base']);
        $this->assertSame(
            ['default' => ['base' => 'natural']],
            $this->blicks(['effects.boxShadow' => ['default' => ['base' => 'natural']]], 'blicks/box')['effects.boxShadow']
        );
    }

    public function test_children_are_rewritten_and_foreign_blocks_kept(): void
    {
        $spec = SiteTokens::apply(BlockSpec::fromArray([
            'name' => 'blicks/box',
            'innerBlocks' => [
                ['name' => 'blicks/text', 'blicks' => ['typography.fontSize' => ['default' => ['base' => 'large']]]],
                ['name' => 'core/paragraph', 'markup' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->'],
            ],
        ]), self::SITE);

        $this->assertSame('var(--blicks-fontSize-large)', $spec->innerBlocks[0]->blicks['typography.fontSize']['default']['base']);
        $this->assertTrue($spec->innerBlocks[1]->isOpaque());
    }
}
