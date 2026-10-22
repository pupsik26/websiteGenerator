{{-- Hero, вариант b: текст слева, фото мастера справа (без фото — текст слева на всю ширину) --}}
@php $photo = $project->masterPhotoUrl(); @endphp
<section class="hero hero-split {{ $photo ? '' : 'hero-split-solo' }}">
    <div class="container hero-split-grid">
        <div class="hero-text">
            <div class="badge">
                {{ $project->raw_data['name_niche'] }}
            </div>

            <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
            <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

            <a href="{{ $project->phone_url }}" class="btn">
                {{ $project->ai_content['hero']['cta_button'] }}
            </a>
        </div>

        @if($photo)
            <div class="hero-media">
                <img src="{{ $photo }}" alt="{{ $project->raw_data['name_niche'] }}" class="hero-photo" width="480" height="560">
            </div>
        @endif
    </div>
</section>
