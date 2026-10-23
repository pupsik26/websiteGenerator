<?php

namespace App\Services;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\DTO\TierSettings;
use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteIcon;

/**
 * Один запрос к ИИ + разбор и проверка ответа.
 *
 * Повторы здесь намеренно не делаются: ими управляет GenerateSiteJob ($tries, $backoff),
 * иначе повторы умножаются (3 × 3 = 9 платных запросов) и Job не укладывается в свой таймаут.
 */
class AiService
{
    private const array HERO_FIELDS = ['headline', 'subheadline', 'cta_button'];

    private const array ABOUT_FIELDS = ['title', 'text'];

    public function __construct(
        private readonly AiProviderInterface $aiProvider,
        private readonly LandingPromptBuilder $promptBuilder,
        private readonly DesignPresetService $designPresets,
    ) {}

    /**
     * Сгенерировать контент сайта на уровне $settings->tier. Модель, таймаут и лимит токенов берутся из настроек уровня.
     *
     * Возвращает hero, services, about и по уровню: process, faq, seo. Ключи layout (список вида "hero-b")
     * theme (значение ProjectTheme) и design_preset (ключ config/design_presets.php) — это не контент,
     * а оформление, их сохраняют в колонки проекта.
     *
     * @return array<string, mixed>
     *
     * @throws AiGenerationException
     */
    public function generateLandingContent(ProjectData $data, TierSettings $settings): array
    {
        $prompt = $this->promptBuilder->buildForLanding($data, $settings);

        $rawResponse = $this->aiProvider->generate($prompt, $settings->aiModel, $settings->aiTimeout, $settings->aiMaxTokens);
        $content = $this->parseJsonResponse($rawResponse);

        return $this->validateStructure($content, $data, $settings);
    }

    private function parseJsonResponse(string $response): array
    {
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', trim($response));
        $cleaned = trim(preg_replace('/\s*```\s*$/', '', $cleaned));

        $jsonString = preg_match('/\{[\s\S]*\}/', $cleaned, $matches) ? $matches[0] : $cleaned;

        $data = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            throw AiGenerationException::invalidJson($response);
        }

        return $data;
    }

    /**
     * Проверяет структуру и типы: каждое текстовое поле должно быть непустой строкой,
     * иначе шаблон сайта упадёт с 500 при выводе массива через {{ }}.
     * Возвращает только известные поля. Ключ иконки услуги сводится к списку SiteIcon: неизвестный или пустой
     * ключ заменяется иконкой по умолчанию.
     */
    private function validateStructure(array $data, ProjectData $input, TierSettings $settings): array
    {
        $hero = $this->requireStrings($data['hero'] ?? null, self::HERO_FIELDS, 'hero');
        $about = $this->requireStrings($data['about'] ?? null, self::ABOUT_FIELDS, 'about');

        $titles = LandingPromptBuilder::inputServices($input, $settings);
        $aiServices = $data['services'] ?? null;

        if (! is_array($aiServices) || ! array_is_list($aiServices) || count($aiServices) < count($titles)) {
            throw AiGenerationException::invalidStructure('поле services должно содержать описание каждой введённой услуги ('.count($titles).')');
        }

        // Услуг ровно столько, сколько ввёл клиент, названия и порядок — его; от ИИ только описание и иконка
        $services = [];
        foreach ($titles as $index => $title) {
            $service = $aiServices[$index];
            $item = $this->requireStrings($service, ['description'], "services[{$index}]");
            $services[] = ['title' => $title, 'description' => $item['description'], 'icon' => SiteIcon::fromServiceKey(is_string($service['icon'] ?? null) ? $service['icon'] : '')->value];
        }

        $result = [
            'hero' => $hero,
            'services' => $services,
            'about' => $about,
        ];

        return $result + $this->extraBlocks($data, $input, $settings);
    }

    /**
     * Дополнительные блоки платных уровней. Это необязательная часть: битый или лишний блок отбрасывается,
     * а не валит всю генерацию. Цены, отзывы, график и район сюда не попадают никогда: любые такие ключи
     * в ответе ИИ игнорируются, эти данные приходят только из формы.
     *
     * @return array<string, mixed>
     */
    private function extraBlocks(array $data, ProjectData $input, TierSettings $settings): array
    {
        $extra = [];

        if ($settings->allowsBlock(SiteBlock::PROCESS)) {
            $steps = $this->normalizeItems($data['process']['steps'] ?? null, ['title', 'text'], 6);
            $title = $this->cleanString($data['process']['title'] ?? null) ?? 'Как я работаю';

            if (count($steps) >= 2) {
                $extra['process'] = ['title' => $title, 'steps' => $steps];
            }
        }

        if ($settings->allowsBlock(SiteBlock::FAQ)) {
            $faq = $this->normalizeItems($data['faq'] ?? null, ['question', 'answer'], 6);

            if (count($faq) >= 2) {
                $extra['faq'] = $faq;
            }
        }

        foreach ([SiteBlock::ADVANTAGES->value => [3, 4, 'Почему выбирают меня'], SiteBlock::GUARANTEES->value => [2, 3, 'Мои гарантии']] as $key => [$min, $max, $defaultTitle]) {
            if (! $settings->allowsBlock(SiteBlock::from($key))) {
                continue;
            }

            $items = $this->normalizeItems($data[$key]['items'] ?? null, ['title', 'text'], $max);

            if (count($items) >= $min) {
                $extra[$key] = ['title' => $this->cleanString($data[$key]['title'] ?? null) ?? $defaultTitle, 'items' => $items];
            }
        }

        if ($settings->allowsBlock(SiteBlock::OFFER)) {
            $offerTitle = $this->cleanString($data['offer']['title'] ?? null);
            $offerText = $this->cleanString($data['offer']['text'] ?? null);

            if ($offerTitle !== null && $offerText !== null) {
                $extra['offer'] = ['title' => mb_substr($offerTitle, 0, 80), 'text' => mb_substr($offerText, 0, 240)];
            }
        }

        if ($settings->seo) {
            $title = $this->cleanString($data['seo']['title'] ?? null);
            $description = $this->cleanString($data['seo']['description'] ?? null);

            if ($title !== null && $description !== null) {
                $extra['seo'] = ['title' => mb_substr($title, 0, 70), 'description' => mb_substr($description, 0, 200)];
            }
        }

        if ($settings->variants) {
            $layout = $this->normalizeLayout($data['layout'] ?? null, $settings);

            if ($layout !== []) {
                $extra['layout'] = $layout;
            }
        }

        if ($this->promptBuilder->asksDesignPreset($input, $settings)) {
            $extra['design_preset'] = $this->resolveDesignPreset($data['design_preset'] ?? null, $input);

            return $extra;
        }

        $theme = $data['theme'] ?? null;

        if ($settings->aiTheme && $input->themePreference === ProjectTheme::AI_CHOICE
            && is_string($theme) && in_array($theme, $settings->themes, true) && ProjectTheme::tryFrom($theme)) {
            $extra['theme'] = $theme;
        }

        return $extra;
    }

    /**
     * Ключ дизайн-пресета: ответ ИИ, если такой ключ есть в конфиге; иначе подбор по словам сферы и услуг;
     * иначе пресет по умолчанию. Генерация из-за пресета не падает никогда.
     */
    private function resolveDesignPreset(mixed $key, ProjectData $input): string
    {
        $key = is_string($key) ? strtolower(trim($key)) : null;

        if ($this->designPresets->find($key)) {
            return $key;
        }

        return $this->designPresets->matchByNiche($this->designPresets->nicheText($input)) ?? $this->designPresets->default()->key;
    }

    /**
     * Порядок и варианты блоков: только известные ключи вида "hero-b", доступные на уровне, каждый блок один раз.
     * Контакты ставятся последними.
     *
     * @return list<string>
     */
    private function normalizeLayout(mixed $layout, TierSettings $settings): array
    {
        if (! is_array($layout)) {
            return [];
        }

        $allowed = array_flip($this->promptBuilder->allowedLayoutKeys($settings));
        $result = [];

        foreach ($layout as $entry) {
            $key = is_string($entry) ? strtolower(trim($entry)) : '';
            $key = str_contains($key, '-') ? $key : $key.'-'.SiteBlock::DEFAULT_VARIANT;
            $block = explode('-', $key)[0];

            if (isset($allowed[$key]) && ! isset($result[$block])) {
                $result[$block] = $key;
            }
        }

        if (! isset($result[SiteBlock::CONTACTS->value])) {
            $result[SiteBlock::CONTACTS->value] = SiteBlock::CONTACTS->value.'-'.SiteBlock::DEFAULT_VARIANT;
        } else {
            $contacts = $result[SiteBlock::CONTACTS->value];
            unset($result[SiteBlock::CONTACTS->value]);
            $result[SiteBlock::CONTACTS->value] = $contacts;
        }

        return $result === [SiteBlock::CONTACTS->value => 'contacts-a'] ? [] : array_values($result);
    }

    /**
     * Список объектов с обязательными текстовыми полями; некорректные элементы пропускаются
     *
     * @param  list<string>  $fields
     * @return list<array<string, string>>
     */
    private function normalizeItems(mixed $items, array $fields, int $limit): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            return [];
        }

        $result = [];

        foreach ($items as $item) {
            $row = [];

            foreach ($fields as $field) {
                $value = is_array($item) ? $this->cleanString($item[$field] ?? null) : null;

                if ($value === null) {
                    continue 2;
                }

                $row[$field] = $value;
            }

            $result[] = $row;
        }

        return array_slice($result, 0, $limit);
    }

    private function cleanString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function requireStrings(mixed $block, array $fields, string $path): array
    {
        if (! is_array($block)) {
            throw AiGenerationException::invalidStructure("блок {$path} отсутствует или не является объектом");
        }

        $result = [];
        foreach ($fields as $field) {
            $value = $block[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                throw AiGenerationException::invalidStructure("в {$path} нет строкового поля {$field}");
            }

            $result[$field] = trim($value);
        }

        return $result;
    }
}
