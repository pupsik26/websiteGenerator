{{-- Hero, вариант e (Pro): крупная типографика на цветном фоне акцента; справа фото мастера или иллюстрация ниши --}}
@php $photo = $project->masterPhotoUrl(); @endphp
<section class="hero hero-bold">
    <div class="container hero-bold-grid">
        <div class="hero-bold-text">
            <div class="badge">
                {{ $project->displayName() }}
            </div>

            <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
            <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

            <a href="{{ $project->phone_url }}" class="btn btn-lg">
                {{ $project->ai_content['hero']['cta_button'] }}
            </a>
        </div>

        @if($photo)
            <img src="{{ $photo }}" alt="{{ $project->displayName() }}" class="hero-bold-photo" width="480" height="560" fetchpriority="high">
        @else
            @include('site.partials.illustration')
        @endif
    </div>
</section>
