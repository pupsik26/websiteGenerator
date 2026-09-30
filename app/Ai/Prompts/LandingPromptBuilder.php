<?php

namespace App\Ai\Prompts;

use App\DTO\ProjectData;

class LandingPromptBuilder
{
    /**
     * Построить промпт для генерации контента лендинга
     */
    public function buildForLanding(ProjectData $data): string
    {
        $servicesList = $this->formatServices($data->services);
        $portfolioHint = $data->portfolioLink ? "\n- Портфолио/примеры работ: {$data->portfolioLink}" : "";

        return <<<PROMPT
            Сгенерируй контент для лендинга мастера/предпринимателя. Верни СТРОГО валидный JSON следующей структуры:

            {
              "hero": {
                "headline": "Цепляющий заголовок до 8 слов. Без воды, конкретика.",
                "subheadline": "Подзаголовок с УТП до 15 слов. Что получит клиент.",
                "cta_button": "Текст кнопки призыва к действию (2-4 слова)"
              },
              "services": [
                {
                  "title": "Название услуги (3-5 слов)",
                  "description": "Краткое описание выгоды для клиента (1 предложение)",
                  "icon": "Подходящий эмодзи (один символ)"
                }
              ],
              "about": {
                "title": "Заголовок блока (3-5 слов)",
                "text": "Текст о себе, вызывающий доверие. 2-3 предложения. Конкретика: опыт, достижения, подход."
              },
              "theme_hint": "Одна из тем: midnight, sunset, forest, lavender, mono"
            }

            ДАННЫЕ КЛИЕНТА:
            - Имя и сфера: {$data->nameNiche}
            - Услуги: {$servicesList}
            - Город: {$data->city}{$portfolioHint}

            ТРЕБОВАНИЯ К ТЕКСТАМ:
            1. Пиши на русском языке.
            2. Тон: уверенный, дружелюбный, конкретный.
            3. ЗАПРЕЩЕНО использовать клише: "лидеры рынка", "индивидуальный подход", "широкий спектр".
            4. В массиве services должно быть РОВНО 4 элемента. Выбери 4 самые сильные и маржинальные услуги из списка клиента.
            5. Поле theme_hint выбери по сфере (midnight - технические, sunset - праздники/еда, forest - здоровье/эко, lavender - красота/премиум, mono - бизнес/юристы).

            Верни ТОЛЬКО JSON. Никакого текста до или после.
        PROMPT;
    }

    /**
     * Форматирует список услуг для промпта
     */
    private function formatServices(string $services): string
    {
        $items = preg_split('/[,;\n]+/', $services);
        $items = array_filter(array_map('trim', $items));
        $items = array_slice($items, 0, 6);

        return implode("\n- ", array_values($items));
    }
}
