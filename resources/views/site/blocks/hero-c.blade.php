{{-- Hero, вариант c: крупная акцентная панель с короткими фактами --}}
@use('App\Enums\SiteIcon')
@php $experience = $project->experienceLabel(); @endphp
<section class="hero hero-panel-wrap">
    <div class="container">
        <div class="hero-panel">
            <div class="badge">
                {{ $project->raw_data['name_niche'] }}
            </div>

            <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
            <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

            <a href="{{ $project->phone_url }}" class="btn">
                {{ $project->ai_content['hero']['cta_button'] }}
            </a>

            <ul class="hero-facts">
                @if($experience)
                    <li>{!! SiteIcon::BRIEFCASE->svg() !!}<span>{{ $experience }} опыта</span></li>
                @endif
                <li>{!! SiteIcon::MAP_PIN->svg() !!}<span>{{ $project->raw_data['city'] }}</span></li>
            </ul>
        </div>
    </div>
</section>
