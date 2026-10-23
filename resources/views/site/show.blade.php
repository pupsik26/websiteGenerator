<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->seoTitle() }}</title>
    <meta name="description" content="{{ $project->seoDescription() }}">
    @if($project->hasSeoMeta())
        <meta name="robots" content="{{ $project->isIndexable() ? 'index,follow' : 'noindex,nofollow' }}">
        <link rel="canonical" href="{{ $project->url }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $project->seoTitle() }}">
        <meta property="og:description" content="{{ $project->seoDescription() }}">
        <meta property="og:url" content="{{ $project->url }}">
    @else
        <meta name="robots" content="noindex,nofollow">
    @endif

    <!-- Динамические CSS-переменные из Enum -->
    @php
        $colors = $project->theme->colors();
        $designPreset = $project->designPreset();
        $proDesign = $project->proDesignPreset();
    @endphp
    <style>
        :root {
            --bg-color: {{ $colors['bg'] }};
            --text-color: {{ $colors['text'] }};
            --accent-color: {{ $colors['accent'] }};
        }
    </style>

    <!-- Наши стили (шрифт Inter подключается внутри, из public/fonts) -->
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">

    @if($designPreset)
        <!-- Дизайн-пресет тарифа Pro: после site.css, чтобы перекрыть его значения по умолчанию -->
        @if($designPreset->fonts['css'])
            <link rel="stylesheet" href="{{ asset($designPreset->fonts['css']) }}">
        @endif
        <style>
            :root {
            {{-- Значения только из config/design_presets.php; экранирование HTML сломало бы кавычки в стеках шрифтов --}}
            @foreach($designPreset->cssVariables() as $variable => $value)
                {{ $variable }}: {!! $value !!};
            @endforeach
            }
        </style>
    @endif

    @if($proDesign)
        <link rel="icon" type="image/svg+xml" href="{{ $project->monogramFavicon() }}">
    @endif

    <!-- Telegram WebApp (опционально, если сайт открывается внутри Telegram) -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script>
        if (window.Telegram && window.Telegram.WebApp) {
            window.Telegram.WebApp.ready();
            window.Telegram.WebApp.expand();
        }
    </script>
</head>
@if($proDesign)
<body data-style="{{ $proDesign->styleKey }}" data-decor="{{ $proDesign->decor }}">
@include('site.partials.pro-header')
@elseif($designPreset)
<body data-style="{{ $designPreset->styleKey }}">
@else
<body>
@endif
@use('App\Enums\SiteIcon')

{{-- Порядок и варианты блоков из Project::sections(): блок hero-b = resources/views/site/blocks/hero-b.blade.php --}}
@foreach($project->sections() as $section)
    @include('site.blocks.'.$section['name'].'-'.$section['variant'])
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

<script src="{{ asset('js/site.js') }}" defer></script>
</body>
</html>
