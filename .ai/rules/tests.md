---
paths:
  - 'tests/**'
---

# Tests

## Тестовые данные без фабрик
Записи в тестах создавай через Model::create() в приватных хелперах теста (project(), validPayload()), а не фабриками. AiProviderInterface подменяй анонимным классом через $this->app->instance(), сервисы Telegram — через $this->mock(). Unit-тесты наследуют PHPUnit\Framework\TestCase и создают сервис вручную.
