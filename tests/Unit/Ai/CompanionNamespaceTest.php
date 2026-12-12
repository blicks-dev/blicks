<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Ai;

use Blicks\Ai\Catalog\BlockCatalog;
use Blicks\Ai\Spec\BlockShapes;
use Blicks\Ai\Spec\BlockSpec;
use Blicks\Ai\Spec\SpecParser;
use Blicks\Ai\Spec\SpecSerializer;
use Blicks\Ai\Spec\SpecValidator;
use Blicks\Core\BlockNamespaces;
use Blicks\Core\Plugin as BlicksPlugin;
use PHPUnit\Framework\TestCase;

/**
 * A companion's own namespace (`blicks-kits/*`), added through `blicks_block_namespaces`: its
 * blocks are listed, described, validated, read and written as specs — and refused, as before,
 * on a site where no companion added it.
 */
final class CompanionNamespaceTest extends TestCase
{
    private const TRIP_INFO = [
        'name' => 'blicks-kits/trip-info',
        'title' => 'Trip info',
        'description' => 'The facts of the trip around it.',
        'supports' => ['blicks' => ['controls' => ['layout.width', 'spacing.*'], 'states' => ['default']]],
        'attributes' => [
            'uniqueId' => ['type' => 'string'],
            'blicks' => ['type' => 'object', 'default' => []],
            'layout' => ['type' => 'string', 'enum' => ['grid', 'spec'], 'default' => 'grid'],
        ],
    ];

    /** Named like one of ours on purpose: it must not shadow `blicks/heading`. */
    private const HEADING = [
        'name' => 'blicks-kits/heading',
        'title' => 'Kits heading',
        'attributes' => [],
    ];

    protected function setUp(): void
    {
        BlicksPlugin::boot(dirname(__DIR__, 3) . '/blicks.php');
        $this->reset();
    }

    protected function tearDown(): void
    {
        $this->reset();
    }

    private function reset(): void
    {
        blicks_test_reset_filters();
        BlockNamespaces::reset();
        BlockCatalog::reset();
        BlockShapes::reset();
    }

    private function kits(): void
    {
        blicks_test_add_filter('blicks_block_namespaces', static fn (array $ns): array => [...$ns, 'blicks-kits']);
        blicks_test_add_filter('blicks_ai_block_catalog', static fn (array $blocks): array => $blocks + [
            'blicks-kits/trip-info' => self::TRIP_INFO,
            'blicks-kits/heading' => self::HEADING,
        ]);
        blicks_test_add_filter('blicks_spec_shapes', static fn (array $shapes): array => $shapes + [
            'blicks-kits/trip-info' => ['dynamic' => true],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function parsedPage(): array
    {
        return [
            [
                'blockName' => 'blicks-kits/trip-info',
                'attrs' => ['uniqueId' => 'a1b2c3d4', 'layout' => 'spec', 'blicks' => ['spacing.padding' => ['default' => ['base' => ['top' => 'md']]]]],
                'innerBlocks' => [
                    ['blockName' => 'blicks/box', 'attrs' => ['uniqueId' => 'e5f6a7b8'], 'innerBlocks' => []],
                ],
            ],
        ];
    }

    public function test_a_companion_block_is_listed_and_described(): void
    {
        $this->kits();

        $this->assertContains('blicks-kits/trip-info', BlockCatalog::names());
        $this->assertArrayHasKey('blicks-kits/trip-info', BlockCatalog::all());
        $this->assertSame('Trip info', BlockCatalog::describe('blicks-kits/trip-info')['title']);
        $this->assertContains('spacing.padding', BlockCatalog::describe('blicks-kits/trip-info')['controls']);
        $this->assertSame(['blicks' => [], 'layout' => 'grid'], BlockCatalog::defaults('blicks-kits/trip-info'));
    }

    public function test_a_companion_block_does_not_shadow_one_of_ours(): void
    {
        $ours = BlockCatalog::describe('blicks/heading')['title'];
        $this->reset();
        $this->kits();

        $this->assertSame($ours, BlockCatalog::describe('blicks/heading')['title']);
        $this->assertSame('Kits heading', BlockCatalog::describe('blicks-kits/heading')['title']);
        $this->assertContains('blicks/heading', BlockCatalog::names());
        $this->assertContains('blicks-kits/heading', BlockCatalog::names());
    }

    public function test_a_companion_block_is_accepted_in_a_spec(): void
    {
        $this->kits();

        $spec = BlockSpec::fromArray([
            'name' => 'blicks-kits/trip-info',
            'attributes' => ['layout' => 'spec'],
            'blicks' => ['spacing.padding' => ['default' => ['base' => ['top' => 'md']]]],
            'innerBlocks' => [['name' => 'blicks/box']],
        ]);

        $this->assertSame([], SpecValidator::validate($spec));
        $this->assertTrue(BlockShapes::supports('blicks-kits/trip-info'));
        $this->assertSame([], SpecSerializer::unsupported([$spec]));
    }

    public function test_a_companion_block_may_not_be_sent_as_markup(): void
    {
        $this->kits();

        $errors = SpecValidator::validate(new BlockSpec('blicks-kits/trip-info', [], [], [], '<!-- wp:blicks-kits/trip-info /-->'));

        $this->assertStringContainsString('is a Blicks block', implode("\n", array_column($errors, 'message')));
    }

    public function test_a_page_holding_a_companion_block_reads_and_writes_back(): void
    {
        $this->kits();

        $read = SpecParser::fromParsedBlocks(self::parsedPage());

        $this->assertFalse($read[0]->isOpaque());
        $this->assertSame(['uniqueId' => 'a1b2c3d4', 'layout' => 'spec'], $read[0]->attributes);
        $this->assertSame('blicks/box', $read[0]->innerBlocks[0]->name);

        // What get-post-layout hands an agent, sent straight back.
        $back = BlockSpec::fromArray(json_decode((string) wp_json_encode($read[0]->toArray()), true));

        // The markup itself is checked against real WordPress in the integration suite
        // (`CompanionNamespaceLayoutTest`): the block serializer is not stubbed here.
        $this->assertSame([], SpecValidator::validate($back));
        $this->assertSame([], SpecSerializer::unsupported([$back]));
    }

    public function test_without_the_filter_a_companion_block_is_still_refused(): void
    {
        blicks_test_add_filter('blicks_ai_block_catalog', static fn (array $blocks): array => $blocks + ['blicks-kits/trip-info' => self::TRIP_INFO]);
        blicks_test_add_filter('blicks_spec_shapes', static fn (array $shapes): array => $shapes + ['blicks-kits/trip-info' => ['dynamic' => true]]);

        $this->assertNotContains('blicks-kits/trip-info', BlockCatalog::names());
        $this->assertFalse(BlockShapes::supports('blicks-kits/trip-info'));

        $refused = SpecValidator::validate(BlockSpec::fromArray(['name' => 'blicks-kits/trip-info']));
        $this->assertStringContainsString('is not a Blicks block', implode("\n", array_column($refused, 'message')));

        // Read back, it is another plugin's block: opaque markup.
        $this->assertTrue(SpecParser::fromParsedBlocks(self::parsedPage())[0]->isOpaque());
    }
}
