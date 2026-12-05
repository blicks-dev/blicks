<?php

declare(strict_types=1);

namespace Blicks\Tests\Unit\Style;

use Blicks\Style\SafeCss;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The kses allowance for the engine's `--bl-*` values: what an Author's post keeps.
 */
final class SafeCssTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function kept(): array
    {
        return [
            'rgb shadow' => ['--bl-tsh: 0 2px 4px rgb(0 0 0 / 0.25)'],
            'rgba' => ['--bl-bg: rgba(10, 20, 30, 0.5)'],
            'colour mix' => ['--bl-tx: color-mix(in srgb, #ff0000 40%, transparent)'],
            'mix of a mix' => ['--bl-bc: color-mix(in oklch, rgb(1 2 3) 30%, hsl(200 50% 50%))'],
            'filters' => ['--bl-bdf: blur(12px) saturate(1.4)'],
            'drop shadow' => ['--bl-flt: drop-shadow(0 4px 8px rgb(0 0 0 / 0.3))'],
            'easing' => ['--bl-anim-ease: cubic-bezier(0.2, 0, 0, 1)'],
            'dimmed photo' => ['--bl-bg-layers: linear-gradient(color-mix(in srgb, #000 45%, transparent)), url(https://example.com/a.jpg) center / cover no-repeat'],
            'quoted site path' => ['--bl-bg-layers: url("/wp-content/uploads/a.jpg") center'],
            // As core hands it over: it has already accepted and removed the `url(#bl-duotone-…)`.
            'duotone and adjust' => ['filter:  brightness(1.2) contrast(0.9) saturate(0.5) blur(2px)'],
            'adjust only' => ['filter: saturate(1.4)'],
            'gradient of mixes' => ['--bl-bg: linear-gradient(90deg, color-mix(in srgb, rgb(1 2 3) 50%, transparent), hsl(10 50% 50%))'],
        ];
    }

    #[DataProvider('kept')]
    public function test_keeps_engine_values(string $declaration): void
    {
        $this->assertTrue(SafeCss::allow(false, $declaration));
    }

    /** @return array<string, array{string}> */
    public static function dropped(): array
    {
        return [
            'not an engine property' => ['--theme-x: rgb(0 0 0)'],
            'a real property' => ['color: rgb(0 0 0)'],
            'filter with an unknown function' => ['filter: url(#a) expression(alert(1))'],
            'protocol-relative url' => ['--bl-bg-layers: url(//evil.example/p.png) center'],
            'upper-case property' => ['--BL-bg: rgb(0 0 0)'],
            'script url' => ['--bl-bg-layers: linear-gradient(red, blue), url(javascript:alert(1))'],
            'data url' => ['--bl-bg-layers: linear-gradient(red, blue), url(data:image/svg+xml,x)'],
            'url with a bracket inside' => ['--bl-bg-layers: linear-gradient(red, blue), url(https://e.x/a(1).png)'],
            'unknown function' => ['--bl-bg: expression(alert(1))'],
            'unknown function inside a known one' => ['--bl-bg: rgb(attr(data-x))'],
            'known name as a suffix' => ['--bl-bg: xrgb(0 0 0)'],
            'comment' => ['--bl-bg: red /* x */'],
            'backslash' => ['--bl-bg: \\72 ed'],
            'brace' => ['--bl-bg: red}'],
            'ampersand' => ['--bl-bg: red&'],
            'equals' => ['--bl-bg: rgb(0 0 0)=1'],
        ];
    }

    #[DataProvider('dropped')]
    public function test_drops_anything_else(string $declaration): void
    {
        $this->assertFalse(SafeCss::allow(false, $declaration));
    }

    public function test_never_overrides_cores_yes(): void
    {
        $this->assertTrue(SafeCss::allow(true, 'color: red'));
    }

    public function test_adds_the_text_clip_properties_once(): void
    {
        $out = SafeCss::properties(['color', 'background-clip']);
        $this->assertSame(['color', 'background-clip', '-webkit-background-clip', '-webkit-text-fill-color', 'filter'], $out);
    }
}
