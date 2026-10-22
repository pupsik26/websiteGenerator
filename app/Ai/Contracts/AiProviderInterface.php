<?php

namespace App\Ai\Contracts;

use App\Ai\Exceptions\AiGenerationException;

interface AiProviderInterface
{
    /**
     * Отправить запрос к ИИ и получить ответ
     *
     * @param  string  $prompt  Текст промпта
     * @param  string  $model  Модель ИИ (выбирается по уровню сайта)
     * @param  int  $timeout  Таймаут запроса, секунды
     * @param  int  $maxTokens  Максимум токенов в ответе
     * @return string Сырой ответ от ИИ
     *
     * @throws AiGenerationException
     */
    public function generate(string $prompt, string $model, int $timeout = 60, int $maxTokens = 2000): string;
}
