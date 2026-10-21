<?php

namespace App\Ai\Contracts;

use App\Ai\Exceptions\AiGenerationException;

interface AiProviderInterface
{
    /**
     * Отправить запрос к ИИ и получить ответ
     *
     * @param  string  $prompt  Текст промпта
     * @return string Сырой ответ от ИИ
     *
     * @throws AiGenerationException
     */
    public function generate(string $prompt): string;
}
