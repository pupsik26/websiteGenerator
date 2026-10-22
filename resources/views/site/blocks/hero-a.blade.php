{{-- Hero, вариант a: по центру (единственный вариант простого уровня) --}}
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
