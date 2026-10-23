<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Создать сайт</title>

    <!-- Telegram WebApp SDK -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>

    <!-- Наши стили -->
    <link rel="stylesheet" href="{{ asset('css/miniapp.css') }}">
</head>
<body>
<nav class="tabs" id="tabs" hidden role="tablist">
    <button type="button" class="tab is-active" role="tab" data-tab="create" aria-selected="true">Создать сайт</button>
    <button type="button" class="tab" role="tab" data-tab="profile" aria-selected="false">Мой профиль</button>
</nav>

<div id="createView">
<div class="header">
    <h2>🚀 Создаем ваш сайт</h2>
    <p>Заполните данные, и нейросеть напишет продающие тексты</p>
</div>

<form id="createForm">
    {{-- Выбор уровня сайта: показывается, только если пользователю доступно больше одного уровня --}}
    <div class="form-group" id="tierGroup" hidden>
        <label>Уровень сайта</label>
        <div class="tier-selector" id="tierSelector" role="radiogroup" aria-label="Уровень сайта"></div>
    </div>

    <button type="button" class="link-button" id="tiersInfoLink">Что даёт каждый уровень</button>
    <div class="tiers-box" id="formShowcase" hidden></div>

    <div class="form-group">
        <label>Ваше имя *</label>
        <input type="text" name="name" maxlength="100" placeholder="Иван" autocomplete="given-name" required>
    </div>

    <div class="form-group">
        <label>Сфера деятельности *</label>
        <input type="text" name="niche" maxlength="150" placeholder="Ремонт стиральных машин" required>
    </div>

    {{-- Единый редактор услуг: название и цена «от» (цена — с тарифа «Бизнес»). Строки строит miniapp.js --}}
    <div class="form-group" id="servicesGroup">
        <label><span id="servicesLabel">Ваши услуги</span> *</label>
        <div class="rows" id="serviceRows"></div>
        <button type="button" class="add-row" id="addService">+ Добавить услугу</button>
        <p class="field-hint" id="servicesHint"></p>
        <p class="field-hint" id="pricesLockHint" hidden>Цену «от» можно указать с тарифа «Бизнес»: это платная возможность.</p>
        <p class="field-warning" id="servicesWarning" role="alert" hidden></p>
    </div>

    <div class="form-group">
        <label>Ссылка на примеры работ / Портфолио</label>
        <input type="url" name="portfolio_link" placeholder="https://..." inputmode="url">
    </div>

    <div class="form-group">
        <label>Телефон для связи *</label>
        <input type="tel" name="phone" placeholder="+79991234567" required>
    </div>

    <div class="form-group">
        <label>Telegram или WhatsApp (необязательно)</label>
        <input type="text" name="messenger" placeholder="@username или +79991234567">
    </div>

    <div class="form-group">
        <label>Город *</label>
        <input type="text" name="city" placeholder="Москва" required>
    </div>

    <div class="form-group">
        <label>Выберите тему дизайна *</label>
        <div class="theme-selector" id="themeSelector">
            @foreach($themes as $index => $theme)
                @php $ui = $theme->uiData(); @endphp
                <label class="theme-option">
                    <input type="radio" name="theme_preference" value="{{ $theme->value }}" {{ $index === 0 ? 'checked' : '' }}>
                    <div class="theme-preview" style="background: {{ $ui['gradient'] }};">
                        <span class="theme-name">{{ $ui['label'] }}</span>
                    </div>
                </label>
            @endforeach
        </div>
    </div>

    {{-- Расширенные данные: показываются только если уровень пользователя это позволяет (miniapp.js получает /api/form-settings) --}}
    <section class="extra" id="extraFields" hidden>
        <div class="extra-head">
            <h3>Расширенные данные</h3>
            <span class="tier-badge" id="tierBadge"></span>
        </div>
        <p class="extra-hint">Необязательно. Чем больше данных, тем богаче получится сайт.</p>

        <div class="form-group" data-feature="experience" hidden>
            <label>Стаж, лет</label>
            <input type="number" name="experience_years" min="0" max="60" inputmode="numeric" placeholder="10">
        </div>

        <div class="form-group" data-feature="stats" hidden>
            <label>Выполнено проектов или заказов</label>
            <input type="number" name="projects_done" min="1" max="1000000" inputmode="numeric" placeholder="250">
        </div>

        <div class="form-group" data-feature="stats" hidden>
            <label>Довольных клиентов</label>
            <input type="number" name="happy_clients" min="1" max="1000000" inputmode="numeric" placeholder="180">
            <p class="extra-hint">Эти цифры и стаж превращаются в блок «Счётчики». Указывайте только правду. Блок покажется, если заполнено хотя бы два значения.</p>
        </div>

        <div class="form-group" data-feature="reviews" hidden>
            <label>Отзывы клиентов (до 3)</label>
            <div class="rows" id="reviewRows"></div>
            <button type="button" class="add-row" id="addReview">Добавить отзыв</button>
        </div>

        <div class="form-group" data-feature="coverage" hidden>
            <label>График работы</label>
            <input type="text" name="work_schedule" maxlength="255" placeholder="Пн-Сб 9:00-20:00">
        </div>

        <div class="form-group" data-feature="coverage" hidden>
            <label>Район выезда</label>
            <input type="text" name="service_area" maxlength="255" placeholder="Москва и область">
        </div>

        <div class="form-group" data-feature="photos" hidden>
            <label>Ваше фото</label>
            <input type="file" name="master_photo" accept="image/jpeg,image/png,image/webp">
        </div>

        <div class="form-group" data-feature="photos" hidden>
            <label>Фото ваших работ (<span id="workPhotosLimit">до 3</span>)</label>
            <input type="file" name="work_photos" accept="image/jpeg,image/png,image/webp" multiple>
            <p class="field-hint">JPG, PNG или WebP, до <span id="photoSizeLimit">8</span> МБ каждое</p>
        </div>
    </section>
</form>
</div>

{{-- Вкладка «Мой профиль»: наполняется miniapp.js из /api/profile --}}
<section id="profileView" hidden>
    <div class="profile-summary" id="profileSummary"></div>
    <div class="site-list" id="siteList"></div>
    <div class="tiers-box" id="tiersShowcase"></div>

    {{-- Обратная связь о сервисе: сообщение уходит автору сервиса в Telegram --}}
    <section class="feedback-box" aria-labelledby="feedbackTitle">
        <h3 class="tiers-title" id="feedbackTitle">Обратная связь</h3>
        <p class="field-hint">Что понравилось, что сломалось, чего не хватает? Сообщение получит автор сервиса.</p>
        <textarea id="feedbackText" rows="4" maxlength="2000" aria-labelledby="feedbackTitle" placeholder="Например: сайт для моей ниши получился слишком строгим"></textarea>
        <button type="button" class="btn btn-primary" id="feedbackSend">Отправить</button>
        <p class="field-hint" id="feedbackStatus" role="status" aria-live="polite"></p>
    </section>
</section>

{{-- Экран загрузки --}}
<div class="loader-overlay" id="loader">
    <div class="spinner"></div>
    <div class="loader-text">Отправляем данные нейросети...</div>
    <div class="loader-subtext">Это займет пару секунд</div>
</div>

{{-- Наш JavaScript --}}
<script src="{{ asset('js/miniapp.js') }}"></script>
</body>
</html>
