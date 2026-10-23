{{-- Hero, вариант b: текст слева, фото мастера справа (без фото — текст слева на всю ширину, на Pro — иллюстрация ниши) --}}
@php
    $photo = $project->masterPhotoUrl();
    $illustrated = ! $photo && $project->proDesignPreset();
@endphp
<section class="hero hero-split {{ $photo || $illustrated ? '' : 'hero-split-solo' }}">
    <div class="container hero-split-grid">
        <div class="hero-text">
            <div class="badge">
                {{ $project->displayName() }}
            </div>

            <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
            <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

            <a href="{{ $project->phone_url }}" class="btn">
                {{ $project->ai_content['hero']['cta_button'] }}
            </a>
        </div>

        @if($photo)
            <div class="hero-media">
                <img src="{{ $photo }}" alt="{{ $project->displayName() }}" class="hero-photo" width="480" height="560">
            </div>
        @elseif($illustrated)
            <div class="hero-media">
                @include('site.partials.illustration')
            </div>
        @endif
    </div>
</section>
