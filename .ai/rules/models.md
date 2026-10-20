---
paths:
  - 'app/Models/**'
---

# Models

## Скоупы через scopeXxx и хелперы isXxx
Локальные скоупы пиши методами scopeXxx(Builder $query): Builder, без атрибута #[Scope]. Проверки статуса оформляй хелперами isXxx() на модели.
