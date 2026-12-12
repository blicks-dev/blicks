<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Ai;

use Blicks\Ai\Abilities\CoreAbilities;
use Blicks\Ai\Catalog\BlockCatalog;
use Blicks\Core\Plugin as BlicksPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The ability table. These are security tests as much as anything: who may call each tool is
 * declared here, and what a client reads to decide whether to ask the user first is the annotation.
 */
final class CoreAbilitiesTest extends TestCase
{
    private const WRITES = ['blicks/save-animation', 'blicks/update-post-layout', 'blicks/create-page', 'blicks/set-post-status'];

    protected function setUp(): void
    {
        BlicksPlugin::boot(dirname(__DIR__, 3) . '/blicks.php');
        BlockCatalog::reset();
    }

    /** @return array<string, array{string}> */
    public static function names(): array
    {
        $names = [];
        foreach (array_keys(CoreAbilities::all()) as $name) {
            $names[$name] = [$name];
        }

        return $names;
    }

    public function test_it_defines_the_expected_abilities(): void
    {
        $this->assertSame(
            [
                'blicks/list-blocks', 'blicks/describe-block', 'blicks/get-design-system', 'blicks/save-animation',
                'blicks/validate-layout', 'blicks/list-posts', 'blicks/get-post-layout',
                'blicks/update-post-layout', 'blicks/create-page', 'blicks/set-post-status',
            ],
            array_keys(CoreAbilities::all())
        );
    }

    #[DataProvider('names')]
    public function test_every_ability_declares_a_permission_and_no_callback_of_its_own(string $name): void
    {
        $args = CoreAbilities::all()[$name];

        $this->assertArrayHasKey('permission', $args);
        $this->assertArrayNotHasKey('permission_callback', $args, 'the provider builds callbacks from declarations');
        foreach (['label', 'description', 'category', 'input_schema', 'execute_callback'] as $key) {
            $this->assertArrayHasKey($key, $args, "{$name} lacks {$key}");
        }
    }

    public function test_tools_on_one_post_are_gated_on_that_post_not_on_editing_in_general(): void
    {
        foreach (['blicks/get-post-layout', 'blicks/update-post-layout', 'blicks/set-post-status'] as $name) {
            $permission = CoreAbilities::all()[$name]['permission'];
            $this->assertSame('edit_post', $permission['cap'], $name);
            $this->assertSame('id', $permission['arg'], $name);
        }

        $this->assertSame('status', CoreAbilities::all()['blicks/set-post-status']['permission']['publishArg']);
        $this->assertSame('create_posts', CoreAbilities::all()['blicks/create-page']['permission']['typeCap']);
    }

    public function test_read_tools_need_the_editor_capability_not_just_a_login(): void
    {
        foreach (['blicks/list-blocks', 'blicks/describe-block', 'blicks/get-design-system', 'blicks/list-posts'] as $name) {
            $this->assertSame('edit_posts', CoreAbilities::all()[$name]['permission'], $name);
        }

        $this->assertSame(['cap' => 'edit_posts', 'previewArg' => 'previewWith'], CoreAbilities::all()['blicks/validate-layout']['permission']);
    }

    public function test_the_layout_tools_take_a_template_and_a_post_to_preview_it_with(): void
    {
        foreach (['blicks/get-post-layout', 'blicks/update-post-layout'] as $name) {
            $args = CoreAbilities::all()[$name];
            $this->assertSame('template', $args['permission']['templateArg'], $name);
            $this->assertSame('previewWith', $args['permission']['previewArg'], $name);
            $this->assertArrayHasKey('template', $args['input_schema']['properties'], $name);
            $this->assertArrayHasKey('previewWith', $args['input_schema']['properties'], $name);
            $this->assertNotContains('id', $args['input_schema']['required'] ?? [], $name);
        }

        $this->assertArrayHasKey('previewWith', CoreAbilities::all()['blicks/validate-layout']['input_schema']['properties']);
    }

    #[DataProvider('names')]
    public function test_nothing_is_offered_on_the_adapters_default_server(string $name): void
    {
        $meta = CoreAbilities::all()[$name]['meta'];

        $this->assertFalse($meta['mcp']['public'], 'one door: the Blicks server, behind its own gate');
        $this->assertArrayNotHasKey('show_in_rest', $meta);
    }

    #[DataProvider('names')]
    public function test_only_the_write_tools_say_they_write(string $name): void
    {
        $annotations = CoreAbilities::all()[$name]['meta']['annotations'];
        $writes = in_array($name, self::WRITES, true);

        $this->assertSame(! $writes, $annotations['readonly'], $name);
    }

    public function test_replacing_a_layout_and_changing_status_are_destructive(): void
    {
        $this->assertTrue(CoreAbilities::all()['blicks/update-post-layout']['meta']['annotations']['destructive']);
        $this->assertTrue(CoreAbilities::all()['blicks/set-post-status']['meta']['annotations']['destructive']);
    }

    public function test_saving_an_animation_needs_the_design_system_capability(): void
    {
        $args = CoreAbilities::all()['blicks/save-animation'];

        $this->assertSame('manage_options', $args['permission'], 'the library is site-wide, as the Design System screen gates it');
        $this->assertFalse($args['meta']['annotations']['destructive'], 'it adds or replaces one entry, never a page');
        $this->assertSame(['slug', 'steps'], $args['input_schema']['required']);
    }

    #[DataProvider('names')]
    public function test_every_input_is_a_closed_object(string $name): void
    {
        $schema = CoreAbilities::all()[$name]['input_schema'];

        $this->assertSame('object', $schema['type']);
        $this->assertFalse($schema['additionalProperties'], "{$name} accepts unknown arguments");
    }

    public function test_block_inputs_are_bounded(): void
    {
        $blocks = CoreAbilities::all()['blicks/update-post-layout']['input_schema']['properties']['blocks'];

        $this->assertSame(\Blicks\Ai\Spec\Limits::MAX_BLOCKS, $blocks['maxItems']);
        $this->assertSame(1500, $blocks['maxItems']);
        $this->assertFalse($blocks['items']['additionalProperties']);
        $this->assertSame(100, $blocks['items']['properties']['name']['maxLength']);
    }

    public function test_describe_block_carries_each_controls_value_schema_and_the_tree_shape(): void
    {
        $described = CoreAbilities::describe('blicks/box');
        $byId = array_column($described['controls'], null, 'id');

        $this->assertArrayHasKey('spacing.padding', $byId);
        $this->assertSame('sides', $byId['spacing.padding']['valueShape']);
        $this->assertSame('spacing', $byId['spacing.padding']['valueSchema']['x-tokens']);
        $this->assertSame('object', $described['valueTree']['type']);
        $this->assertSame(['base', 'tablet', 'mobile'], $described['breakpoints']);
    }

    public function test_describe_block_answers_an_unknown_name_with_the_real_ones(): void
    {
        $this->assertStringContainsString('blicks/box', CoreAbilities::describe('blicks/carousel')['error']);
    }

    public function test_validate_reports_values_the_engine_would_drop(): void
    {
        $result = CoreAbilities::validate([[
            'name' => 'blicks/box',
            'blicks' => ['layout.gapRow' => ['default' => ['base' => '1px; background:url(x)']]],
        ]]);

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid-value', $result['errors'][0]['reason']);
        $this->assertSame('blocks[0].blicks.layout.gapRow.default.base', $result['errors'][0]['path']);
    }

    public function test_validate_reports_a_control_the_block_does_not_allow(): void
    {
        $result = CoreAbilities::validate([['name' => 'blicks/icon', 'blicks' => ['typography.fontSize' => ['default' => ['base' => 'lg']]]]]);

        $this->assertSame('not-allowed', $result['errors'][0]['reason']);
    }

    public function test_validate_refuses_an_oversized_tree_before_looking_at_it(): void
    {
        $result = CoreAbilities::validate(array_fill(0, \Blicks\Ai\Spec\Limits::MAX_BLOCKS + 1, ['name' => 'blicks/box']));

        $this->assertSame('too-large', $result['errors'][0]['reason']);
        $this->assertCount(1, $result['errors']);
    }

    public function test_validate_accepts_a_good_tree(): void
    {
        $this->assertSame(['valid' => true], CoreAbilities::validate([[
            'name' => 'blicks/box',
            'innerBlocks' => [['name' => 'blicks/heading', 'attributes' => ['content' => 'Hi', 'level' => 2]]],
        ]]));
    }

    public function test_validate_reports_a_block_it_cannot_write_before_anything_is_saved(): void
    {
        $result = CoreAbilities::validate([[
            'name' => 'blicks/box',
            'innerBlocks' => [[
                'name' => 'blicks/image',
                'attributes' => ['url' => 'https://example.test/a.jpg', 'duotone' => ['shadows' => '#000000', 'highlights' => '#ffffff']],
            ]],
        ]]);

        $this->assertFalse($result['valid']);
        $this->assertSame('unsupported', $result['errors'][0]['reason']);
        $this->assertStringContainsString('blicks/image (with a duotone filter)', $result['errors'][0]['message']);
    }

    public function test_describe_block_lists_a_list_s_options(): void
    {
        $attributes = CoreAbilities::describe('blicks/list')['attributes'];

        $this->assertSame(['bullets', 'numbers', 'icons', 'plain'], $attributes['kind']['enum']);
        $this->assertSame(['stack', 'row', 'cols'], $attributes['arrange']['enum']);
    }

    public function test_a_loop_may_read_a_source_another_plugin_registers(): void
    {
        $GLOBALS['blicks_test_filters']['blicks_loop_sources'][] = static fn (array $sources): array => $sources + ['acme/trips' => ['label' => 'Trips', 'items' => static fn (): array => []]];
        \Blicks\Data\LoopSources::reset();

        try {
            $loop = ['name' => 'blicks/loop', 'attributes' => ['source' => 'acme/trips'], 'innerBlocks' => [['name' => 'blicks/box', 'attributes' => ['kind' => 'card']]]];
            $this->assertSame(['valid' => true], CoreAbilities::validate([$loop]));
            $this->assertContains('acme/trips', CoreAbilities::describe('blicks/loop')['attributes']['source']['enum']);

            $loop['attributes']['source'] = 'acme/unknown';
            $this->assertSame('invalid-option', CoreAbilities::validate([$loop])['errors'][0]['reason']);
        } finally {
            unset($GLOBALS['blicks_test_filters']['blicks_loop_sources']);
            \Blicks\Data\LoopSources::reset();
        }
    }
}
