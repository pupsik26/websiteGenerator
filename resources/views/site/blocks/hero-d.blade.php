{{-- Hero, вариант d (сложный уровень): крупное фото мастера с плавным переходом в фон, акцентная кнопка; без фото — центрированный текст на акцентном свечении --}}
@use('App\Enums\SiteIcon')
@php $photo = $project->masterPhotoUrl(); @endphp
<section class="hero hero-cover {{ $photo ? 'hero-cover-photo' : 'hero-cover-solo' }}">
    @if($photo)
        <div class="hero-cover-media">
            <img src="{{ $photo }}" alt="{{ $project->displayName() }}" width="720" height="860" fetchpriority="high">
        </div>
    @endif
    <div class="container hero-cover-inner">
        <div class="hero-cover-text">
            <div class="badge">
                {{ $project->displayName() }}
            </div>

            <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
            <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

            <a href="{{ $project->phone_url }}" class="btn btn-lg">
                {!! SiteIcon::PHONE->svg() !!}<span>{{ $project->ai_content['hero']['cta_button'] }}</span>
            </a>
        </div>
    </div>
</section>
