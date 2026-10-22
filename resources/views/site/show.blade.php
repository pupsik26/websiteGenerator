<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->seoTitle() }}</title>
    <meta name="description" content="{{ $project->seoDescription() }}">

    <!-- Динамические CSS-переменные из Enum -->
    @php $colors = $project->theme->colors(); @endphp
    <style>
        :root {
            --bg-color: {{ $colors['bg'] }};
            --text-color: {{ $colors['text'] }};
            --accent-color: {{ $colors['accent'] }};
        }
    </style>

    <!-- Наши стили (шрифт Inter подключается внутри, из public/fonts) -->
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
@use('App\Enums\SiteIcon')

{{-- Порядок блоков задаётся полем layout проекта (hero-a/hero-b/... = блок hero) --}}
@foreach($project->sections() as $section)
    @switch($section['name'])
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
                    @foreach($project->visibleServices() as $service)
                        <div class="service-card">
                            <span class="service-icon">{!! SiteIcon::fromServiceKey((string) ($service['icon'] ?? ''))->svg() !!}</span>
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
                <p class="contacts-lead">Готов обсудить ваш проект и ответить на любые вопросы</p>

                <div class="contacts-grid">
                    <a href="{{ $project->phone_url }}" class="contact-pill">
                        {!! SiteIcon::PHONE->svg() !!}<span>{{ $project->raw_data['phone'] }}</span>
                    </a>

                    @if(!empty($project->raw_data['messenger']))
                        @if($project->messenger_url)
                            <a href="{{ $project->messenger_url }}" class="contact-pill" target="_blank" rel="noopener noreferrer">
                                {!! SiteIcon::MESSAGE_CIRCLE->svg() !!}<span>{{ $project->raw_data['messenger'] }}</span>
                            </a>
                        @else
                            <div class="contact-pill contact-static">
                                {!! SiteIcon::MESSAGE_CIRCLE->svg() !!}<span>{{ $project->raw_data['messenger'] }}</span>
                            </div>
                        @endif
                    @endif

                    @if(!empty($project->raw_data['portfolio_link']))
                        <a href="{{ $project->raw_data['portfolio_link'] }}" class="contact-pill contact-pill-accent" target="_blank" rel="noopener noreferrer">
                            {!! SiteIcon::FOLDER->svg() !!}<span>Смотреть примеры работ</span>
                        </a>
                    @endif

                    <div class="contact-pill contact-static">
                        {!! SiteIcon::MAP_PIN->svg() !!}<span>{{ $project->raw_data['city'] }}</span>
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
        @if($project->showsWatermark())
            <a class="watermark" href="https://t.me/{{ config('services.telegram.bot_username') }}?start=site_{{ $project->id }}" target="_blank" rel="noopener">
                Сайт сделан в {{ config('services.telegram.bot_name') }} за 1 минуту
            </a>
        @endif
    </div>
</footer>

<!-- Закреплённая кнопка «Позвонить» (только на телефоне) -->
<a href="{{ $project->phone_url }}" class="call-fab" aria-label="Позвонить">
    {!! SiteIcon::PHONE->svg() !!}<span>Позвонить</span>
</a>

</body>
</html>
