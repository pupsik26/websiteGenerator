<?php

namespace Tests\Feature;

use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteIcon;
use Tests\TestCase;

/**
 * Целостность config/design_presets.php: форматы цветов, контраст WCAG, ссылки на шрифты, стили и темы.
 */
class DesignPresetsConfigTest extends TestCase
{
    /**
     * Пары цветов и минимальный контраст по WCAG
     *
     * @var array<string, array{0: string, 1: string, 2: float}>
     */
    private const array CONTRAST_PAIRS = [
        'text/bg' => ['text', 'bg', 4.5],
        'muted/bg' => ['muted', 'bg', 4.5],
        'on_cta/cta' => ['on_cta', 'cta', 4.5],
        'on_accent/accent' => ['on_accent', 'accent', 4.5],
        'accent/bg' => ['accent', 'bg', 3.0],
    ];

    private const array COLOR_ROLES = ['bg', 'text', 'accent', 'on_accent', 'cta', 'on_cta', 'card', 'muted', 'border'];

    public function test_default_preset_exists(): void
    {
        $this->assertArrayHasKey(config('design_presets.default'), config('design_presets.presets'));
    }

    public function test_every_preset_has_valid_colors_with_enough_contrast(): void
    {
        foreach ($this->presets() as $key => $preset) {
            $colors = $preset['colors'];
            $this->assertSame(self::COLOR_ROLES, array_keys($colors), "{$key}: набор цветов");

            foreach ($colors as $role => $color) {
                $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $color, "{$key}.{$role}");
            }

            foreach (self::CONTRAST_PAIRS as $name => [$foreground, $background, $minimum]) {
                $ratio = $this->contrast($colors[$foreground], $colors[$background]);
                $this->assertGreaterThanOrEqual($minimum, round($ratio, 2), "{$key}: контраст {$name} = {$ratio}");
            }
        }
    }

    public function test_every_preset_references_existing_fonts_style_and_theme(): void
    {
        $fonts = config('design_presets.fonts');
        $styles = config('design_presets.styles');

        foreach ($this->presets() as $key => $preset) {
            $this->assertNotSame('', trim($preset['label']), "{$key}: название");
            $this->assertArrayHasKey($preset['fonts'], $fonts, "{$key}: пара шрифтов");
            $this->assertArrayHasKey($preset['style'], $styles, "{$key}: стиль");
            $this->assertNotNull(ProjectTheme::tryFrom($preset['fallback_theme']), "{$key}: fallback_theme");
            $this->assertLessThanOrEqual(40, mb_strlen($key), "{$key}: ключ влезает в projects.design_preset");
        }
    }

    public function test_every_preset_references_existing_decor_pattern_and_service_icons(): void
    {
        $decors = config('design_presets.decors');
        $patterns = config('design_presets.patterns');

        foreach ($this->presets() as $key => $preset) {
            $this->assertArrayHasKey($preset['decor'], $decors, "{$key}: декор");
            $this->assertArrayHasKey($preset['pattern'], $patterns, "{$key}: паттерн");
            $this->assertNotEmpty($preset['illustration'], "{$key}: иллюстрация");
            $this->assertSame([], array_values(array_diff($preset['illustration'], SiteIcon::serviceKeys())), "{$key}: иконки иллюстрации");
        }
    }

    public function test_every_pattern_uses_known_blocks_variants_and_ends_with_contacts(): void
    {
        foreach (config('design_presets.patterns') as $key => $pattern) {
            $this->assertSame(SiteBlock::HERO->value, array_key_first($pattern), "{$key}: первым идёт hero");
            $this->assertSame(SiteBlock::CONTACTS->value, array_key_last($pattern), "{$key}: последними контакты");

            foreach ($pattern as $block => $variants) {
                $siteBlock = SiteBlock::tryFrom($block);
                $this->assertNotNull($siteBlock, "{$key}: блок {$block}");
                $this->assertFalse($siteBlock->isPlacedBySystem(), "{$key}: {$block} ставит система");
                $this->assertNotEmpty($variants, "{$key}.{$block}: варианты");
                $this->assertSame([], array_values(array_diff($variants, $siteBlock->variants())), "{$key}.{$block}: варианты");
            }
        }
    }

    public function test_every_preset_has_lowercase_niche_keywords(): void
    {
        foreach ($this->presets() as $key => $preset) {
            $this->assertNotEmpty($preset['niches'], "{$key}: ниши");

            foreach ($preset['niches'] as $niche) {
                $this->assertSame(mb_strtolower($niche), $niche, "{$key}: «{$niche}» в нижнем регистре");
            }
        }
    }

    public function test_every_font_pair_has_local_css_with_cyrillic_woff2(): void
    {
        foreach (config('design_presets.fonts') as $key => $pair) {
            $families = array_unique([$pair['heading'], $pair['body']]);

            if ($pair['css'] === null) {
                $this->assertSame(['Inter'], $families, "{$key}: без CSS допустим только Inter из site.css");

                continue;
            }

            $cssPath = public_path($pair['css']);
            $this->assertFileExists($cssPath, "{$key}: CSS шрифтов");
            $css = (string) file_get_contents($cssPath);
            $this->assertStringNotContainsString('http', $css, "{$key}: внешние запросы");

            foreach ($families as $family) {
                if ($family !== 'Inter') {
                    $this->assertStringContainsString("font-family: '{$family}'", $css, "{$key}: @font-face {$family}");
                }
            }

            preg_match_all("/url\\('([^']+\\.woff2)'\\)/", $css, $matches);
            $this->assertNotEmpty(array_filter($matches[1], fn (string $url): bool => str_contains($url, '-cyrillic-')), "{$key}: woff2 с кириллицей");

            foreach ($matches[1] as $url) {
                $this->assertFileExists(dirname($cssPath).'/'.$url, "{$key}: {$url}");
            }
        }
    }

    /**
     * @return array<string, array{label: string, niches: list<string>, colors: array<string, string>, fonts: string, style: string, fallback_theme: string}>
     */
    private function presets(): array
    {
        $presets = config('design_presets.presets');
        $this->assertNotEmpty($presets);

        return $presets;
    }

    private function contrast(string $first, string $second): float
    {
        $luminances = [$this->luminance($first), $this->luminance($second)];
        rsort($luminances);

        return ($luminances[0] + 0.05) / ($luminances[1] + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
