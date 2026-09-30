<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Создать сайт</title>

    <!-- Telegram WebApp SDK -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>

    <!-- Наши стили -->
    <link rel="stylesheet" href="{{ asset('css/miniapp.css') }}">
</head>
<body>
<div class="header">
    <h2>🚀 Создаем ваш сайт</h2>
    <p>Заполните данные, и нейросеть напишет продающие тексты</p>
</div>

<form id="createForm">
    <div class="form-group">
        <label>Ваше имя и сфера деятельности *</label>
        <input type="text" name="name_niche" placeholder="Иван, ремонт стиральных машин" required>
    </div>

    <div class="form-group">
        <label>4 ключевые услуги (через запятую) *</label>
        <textarea name="services" rows="3" placeholder="Замена подшипника, устранение течи, чистка фильтра, установка" required></textarea>
    </div>

    <div class="form-group">
        <label>Ссылка на примеры работ / Портфолио</label>
        <input type="url" name="portfolio_link" placeholder="https://instagram.com/... или ссылка на фото">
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

    @php
        use App\Enums\ProjectTheme;
        $themes = ProjectTheme::cases();
    @endphp
    <div class="form-group">
        <label>Выберите тему дизайна *</label>
        <div class="theme-selector">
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
</form>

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
