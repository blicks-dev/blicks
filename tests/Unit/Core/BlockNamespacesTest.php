<?php
declare(strict_types=1);

namespace Blicks\Tests\Unit\Core;

use Blicks\Core\BlockNamespaces;
use PHPUnit\Framework\TestCase;

/**
 * `blicks_block_namespaces`: which block names the AI and spec layer treats as Blicks blocks.
 */
final class BlockNamespacesTest extends TestCase
{
    protected function setUp(): void
    {
        blicks_test_reset_filters();
        BlockNamespaces::reset();
    }

    protected function tearDown(): void
    {
        blicks_test_reset_filters();
        BlockNamespaces::reset();
    }

    public function test_by_default_only_blicks_is_family(): void
    {
        $this->assertSame(['blicks'], BlockNamespaces::all());
        $this->assertTrue(BlockNamespaces::isFamily('blicks/box'));
        $this->assertFalse(BlockNamespaces::isFamily('blicks-kits/trip-info'));
        $this->assertFalse(BlockNamespaces::isFamily('core/paragraph'));
        $this->assertFalse(BlockNamespaces::isFamily('blicks'));
        $this->assertFalse(BlockNamespaces::isFamily(''));
    }

    public function test_a_companion_adds_its_namespace(): void
    {
        blicks_test_add_filter('blicks_block_namespaces', static fn (array $ns): array => [...$ns, 'blicks-kits']);

        $this->assertSame(['blicks', 'blicks-kits'], BlockNamespaces::all());
        $this->assertTrue(BlockNamespaces::isFamily('blicks-kits/trip-info'));
        $this->assertTrue(BlockNamespaces::isFamily('blicks/box'));
        $this->assertFalse(BlockNamespaces::isFamily('blicks-kitsx/trip-info'));
    }

    public function test_invalid_names_and_core_are_ignored(): void
    {
        blicks_test_add_filter('blicks_block_namespaces', static fn (): array => ['Acme', 'a/b', '', '1st', 'core', 42, ['x'], 'ok-ns', 'ok-ns']);

        $this->assertSame(['blicks', 'ok-ns'], BlockNamespaces::all());
        $this->assertFalse(BlockNamespaces::isFamily('core/paragraph'));
    }

    public function test_blicks_cannot_be_removed(): void
    {
        blicks_test_add_filter('blicks_block_namespaces', static fn (): string => 'nonsense');
        $this->assertSame(['blicks'], BlockNamespaces::all());

        BlockNamespaces::reset();
        blicks_test_reset_filters();
        blicks_test_add_filter('blicks_block_namespaces', static fn (): array => ['acme']);
        $this->assertSame(['blicks', 'acme'], BlockNamespaces::all());
    }

    public function test_the_answer_is_read_once_per_request(): void
    {
        $this->assertSame(['blicks'], BlockNamespaces::all());

        blicks_test_add_filter('blicks_block_namespaces', static fn (): array => ['acme']);

        $this->assertSame(['blicks'], BlockNamespaces::all());
    }
}
