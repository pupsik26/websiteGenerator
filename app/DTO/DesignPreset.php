<?php

namespace App\DTO;

use App\Enums\ProjectTheme;

/**
 * Дизайн-пресет тарифа Pro из config/design_presets.php: палитра, пара шрифтов и стиль.
 * Собирается в DesignPresetService.
 */
readonly class DesignPreset
{
    /**
     * @param  list<string>  $niches  Ключевые слова ниши в нижнем регистре
     * @param  array{bg: string, text: string, accent: string, on_accent: string, cta: string, on_cta: string, card: string, muted: string, border: string}  $colors
     * @param  array{heading: string, body: string, heading_stack: string, body_stack: string, css: string|null}  $fonts
     * @param  array{radius: string, radius_btn: string, shadow: string, heading_weight: int}  $style
     * @param  array<string, list<string>>  $pattern  Порядок блоков и допустимые варианты каждого (тариф Pro)
     * @param  list<string>  $illustration  Иконки SiteIcon для иллюстрации ниши в hero
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $niches,
        public bool $dark,
        public array $colors,
        public string $fontsKey,
        public array $fonts,
        public string $styleKey,
        public array $style,
        public ProjectTheme $fallbackTheme,
        public string $decor = '',
        public string $patternKey = '',
        public array $pattern = [],
        public array $illustration = [],
    ) {}

    /**
     * CSS-переменные пресета для <style> страницы (выводятся после site.css и перекрывают его значения по умолчанию)
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        return [
            '--bg-color' => $this->colors['bg'],
            '--text-color' => $this->colors['text'],
            '--accent-color' => $this->colors['accent'],
            '--on-accent' => $this->colors['on_accent'],
            '--cta-color' => $this->colors['cta'],
            '--on-cta' => $this->colors['on_cta'],
            '--card-bg' => $this->colors['card'],
            '--muted' => $this->colors['muted'],
            '--card-border' => $this->colors['border'],
            '--font-body' => $this->fonts['body_stack'],
            '--font-heading' => $this->fonts['heading_stack'],
            '--radius-card' => $this->style['radius'],
            '--radius-btn' => $this->style['radius_btn'],
            '--shadow-card' => $this->style['shadow'],
            '--heading-weight' => (string) $this->style['heading_weight'],
        ];
    }

    /**
     * Данные для выбора стиля в Mini App: название, образец цветов и шрифт заголовков
     *
     * @return array{key: string, label: string, colors: array{bg: string, text: string, accent: string, cta: string}, font: string, dark: bool}
     */
    public function uiData(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'colors' => [
                'bg' => $this->colors['bg'],
                'text' => $this->colors['text'],
                'accent' => $this->colors['accent'],
                'cta' => $this->colors['cta'],
            ],
            'font' => $this->fonts['heading'],
            'dark' => $this->dark,
        ];
    }
}
