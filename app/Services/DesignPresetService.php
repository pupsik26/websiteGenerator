<?php

namespace App\Services;

use App\DTO\DesignPreset;
use App\DTO\ProjectData;
use App\Enums\ProjectTheme;

/**
 * Дизайн-пресеты тарифа Pro (config/design_presets.php): поиск, подбор по нише, варианты для смены стиля.
 * Конфиг передаётся в конструктор (регистрация в AppServiceProvider), чтобы сервис создавался и без контейнера.
 */
class DesignPresetService
{
    /** Сколько вариантов предлагать при смене стиля */
    public const int MAX_SUGGESTIONS = 5;

    /** Ключевые слова не длиннее этого совпадают только целым словом («мёд» не находится в «медицина») */
    private const int SHORT_KEYWORD_LENGTH = 3;

    /** @var array<string, DesignPreset>|null */
    private ?array $presets = null;

    /**
     * @param  array{default?: string, presets?: array<string, array<string, mixed>>, fonts?: array<string, array<string, mixed>>, styles?: array<string, array<string, mixed>>, decors?: array<string, array<string, mixed>>, patterns?: array<string, array<string, list<string>>>}  $config
     */
    public function __construct(private readonly array $config) {}

    /**
     * Все пресеты в порядке конфига
     *
     * @return array<string, DesignPreset>
     */
    public function all(): array
    {
        if ($this->presets !== null) {
            return $this->presets;
        }

        $this->presets = [];

        foreach ($this->config['presets'] ?? [] as $key => $preset) {
            $fonts = $this->config['fonts'][$preset['fonts']] ?? null;
            $style = $this->config['styles'][$preset['style']] ?? null;
            $theme = ProjectTheme::tryFrom((string) ($preset['fallback_theme'] ?? ''));

            // Пресет с битой ссылкой не показываем (тест DesignPresetsConfigTest не даёт такому попасть в конфиг)
            if ($fonts === null || $style === null || $theme === null) {
                continue;
            }

            $this->presets[$key] = new DesignPreset(
                key: $key,
                label: $preset['label'],
                niches: $preset['niches'],
                dark: (bool) $preset['dark'],
                colors: $preset['colors'],
                fontsKey: $preset['fonts'],
                fonts: $fonts,
                styleKey: $preset['style'],
                style: $style,
                fallbackTheme: $theme,
                decor: (string) ($preset['decor'] ?? ''),
                patternKey: (string) ($preset['pattern'] ?? ''),
                pattern: (array) ($this->config['patterns'][$preset['pattern'] ?? ''] ?? []),
                illustration: array_values((array) ($preset['illustration'] ?? [])),
            );
        }

        return $this->presets;
    }

    public function find(?string $key): ?DesignPreset
    {
        return $key === null ? null : ($this->all()[$key] ?? null);
    }

    /**
     * Пресет по умолчанию (нейтральный)
     */
    public function default(): DesignPreset
    {
        $presets = $this->all();

        return $presets[$this->config['default'] ?? ''] ?? reset($presets);
    }

    /**
     * Ключ пресета по словам сферы клиента: побеждает пресет с наибольшей суммарной длиной совпавших слов,
     * при равенстве — стоящий выше в конфиге. Null, если совпадений нет.
     */
    public function matchByNiche(string $text): ?string
    {
        $ranked = $this->rankByNiche($text);

        return array_key_first($ranked);
    }

    /**
     * Текст для подбора по нише: сфера (у старых проектов без сферы — имя) и названия услуг
     */
    public function nicheText(ProjectData $data): string
    {
        return implode(' ', [$data->niche !== '' ? $data->niche : $data->name, ...$data->serviceTitles()]);
    }

    /**
     * Варианты для смены стиля (до MAX_SUGGESTIONS): текущий пресет, подобранные по нише,
     * пресет по умолчанию, затем пресеты с той же старой темой, что у первого варианта.
     *
     * @return list<DesignPreset>
     */
    public function suggestionsFor(?string $currentKey, string $nicheText): array
    {
        $keys = [];

        if ($this->find($currentKey)) {
            $keys[] = $currentKey;
        }

        $keys = [...$keys, ...array_keys($this->rankByNiche($nicheText)), $this->default()->key];
        $first = $this->find($keys[0]) ?? $this->default();

        foreach ($this->all() as $key => $preset) {
            if ($preset->fallbackTheme === $first->fallbackTheme) {
                $keys[] = $key;
            }
        }

        $keys = array_slice(array_values(array_unique($keys)), 0, self::MAX_SUGGESTIONS);

        return array_map(fn (string $key): DesignPreset => $this->all()[$key], $keys);
    }

    /**
     * Список для промпта: «ключ — название: слова ниши», по строке на пресет
     */
    public function promptList(): string
    {
        $lines = [];

        foreach ($this->all() as $preset) {
            $lines[] = "- {$preset->key} — {$preset->label}: ".implode(', ', array_slice($preset->niches, 0, 6));
        }

        return implode("\n", $lines);
    }

    /**
     * Пресеты, у которых совпало хотя бы одно слово ниши, по убыванию веса
     *
     * @return array<string, int>
     */
    private function rankByNiche(string $text): array
    {
        $text = $this->normalize($text);

        if ($text === '') {
            return [];
        }

        $scores = [];

        foreach ($this->all() as $key => $preset) {
            $score = 0;

            foreach ($preset->niches as $niche) {
                $niche = $this->normalize($niche);
                $ending = mb_strlen($niche) <= self::SHORT_KEYWORD_LENGTH ? '(?![\p{L}\p{N}])' : '';

                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($niche, '/').$ending.'/u', $text)) {
                    $score += mb_strlen($niche);
                }
            }

            if ($score > 0) {
                $scores[$key] = $score;
            }
        }

        // arsort сохраняет порядок конфига при равных весах
        arsort($scores);

        return $scores;
    }

    private function normalize(string $text): string
    {
        return str_replace('ё', 'е', mb_strtolower(trim($text)));
    }
}
