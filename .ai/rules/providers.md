---
paths:
  - 'app/Providers/**'
---

# Providers

## ИИ-провайдеры через AiProviderInterface
Новый ИИ-провайдер кладётся в app/Ai/Providers, реализует AiProviderInterface и регистрируется в match в AppServiceProvider. Настройки и секреты провайдер получает скалярами через конструктор, config() внутри класса не вызывает. Ошибки бросай через фабрики AiGenerationException::...(), с retryable: false, если повтор бессмыслен.
