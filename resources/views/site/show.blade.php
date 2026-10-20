<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->raw_data['name_niche'] }} | Официальный сайт</title>

    <!-- Шрифты -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Динамические CSS-переменные из Enum -->
    @php $colors = $project->theme->colors(); @endphp
    <style>
        :root {
            --bg-color: {{ $colors['bg'] }};
            --text-color: {{ $colors['text'] }};
            --accent-color: {{ $colors['accent'] }};
        }
    </style>

    <!-- Наши стили -->
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">

    <!-- Telegram WebApp (опционально, если сайт открывается внутри Telegram) -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script>
        if (window.Telegram && window.Telegram.WebApp) {
            window.Telegram.WebApp.ready();
            window.Telegram.WebApp.expand();
        }
    </script>
</head>
<body>

{{-- Порядок блоков задаётся полем layout проекта (hero-a/hero-b/... = блок hero) --}}
@foreach($project->sections() as $section)
    @switch($section)
        @case('hero')
        <!-- Hero Block -->
        <section class="hero">
            <div class="container">
                <div class="badge">
                    {{ $project->raw_data['name_niche'] }}
                </div>

                <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
                <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

                <a href="{{ $project->phone_url }}" class="btn">
                    {{ $project->ai_content['hero']['cta_button'] }}
                </a>
            </div>
        </section>
            @break

        @case('services')
        <!-- Services Block -->
        <section class="services">
            <div class="container">
                <h2 class="section-title">Чем я могу быть полезен</h2>
                <div class="services-grid">
                    @foreach($project->ai_content['services'] as $service)
                        <div class="service-card">
                            <span class="service-icon">{{ $service['icon'] }}</span>
                            <h3>{{ $service['title'] }}</h3>
                            <p>{{ $service['description'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
            @break

        @case('about')
        <!-- About Block -->
        <section class="about">
            <div class="container about-content">
                <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
                <p>{{ $project->ai_content['about']['text'] }}</p>
            </div>
        </section>
            @break

        @case('contacts')
        <!-- Contacts Block -->
        <section class="contacts">
            <div class="container">
                <h2 class="section-title">Свяжитесь со мной</h2>
                <p style="opacity: 0.7; margin-bottom: 32px;">Готов обсудить ваш проект и ответить на любые вопросы</p>

                <div class="contacts-grid">
                    <a href="{{ $project->phone_url }}" class="contact-pill">
                        📞 {{ $project->raw_data['phone'] }}
                    </a>

                    @if(!empty($project->raw_data['messenger']))
                        @if($project->messenger_url)
                            <a href="{{ $project->messenger_url }}" class="contact-pill" target="_blank" rel="noopener noreferrer">
                                💬 {{ $project->raw_data['messenger'] }}
                            </a>
                        @else
                            <div class="contact-pill" style="cursor: default;">
                                💬 {{ $project->raw_data['messenger'] }}
                            </div>
                        @endif
                    @endif

                    @if(!empty($project->raw_data['portfolio_link']))
                        <a href="{{ $project->raw_data['portfolio_link'] }}" class="contact-pill" target="_blank" rel="noopener noreferrer" style="background: var(--accent-color); color: #fff; border-color: var(--accent-color);">
                            📂 Смотреть примеры работ
                        </a>
                    @endif

                    <div class="contact-pill" style="cursor: default; opacity: 0.8;">
                        📍 {{ $project->raw_data['city'] }}
                    </div>
                </div>
            </div>
        </section>
            @break
    @endswitch
@endforeach

<!-- Footer -->
<footer class="footer">
    <div class="container">
        <p>Создано с помощью AI-генератора сайтов</p>
        @if(!$project->is_premium)
            <p style="margin-top: 12px;">
                <a href="#" style="color: var(--accent-color); text-decoration: none; font-weight: 600;">Убрать водяной знак (Premium)</a>
            </p>
        @endif
    </div>
</footer>

</body>
</html>
