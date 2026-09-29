<?php

namespace App\Ai\Contracts;

interface AiProviderInterface
{
    /**
     * Отправить запрос к ИИ и получить ответ
     *
     * @param string $prompt Текст промпта
     * @return string Сырой ответ от ИИ
     * @throws \App\Ai\Exceptions\AiGenerationException
     */
    public function generate(string $prompt): string;
}
