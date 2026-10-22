{{-- О себе, вариант b: фото слева, текст справа --}}
@php
    $photo = $project->masterPhotoUrl();
    $experience = $project->experienceLabel();
@endphp
<section class="about about-split">
    <div class="container about-split-grid {{ $photo ? '' : 'about-split-solo' }}">
        @if($photo)
            <img src="{{ $photo }}" alt="{{ $project->raw_data['name_niche'] }}" class="about-photo" width="420" height="480" loading="lazy">
        @endif
        <div class="about-body">
            <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
            <p>{{ $project->ai_content['about']['text'] }}</p>
            @if($experience)
                <p class="about-fact">Опыт работы: <strong>{{ $experience }}</strong></p>
            @endif
        </div>
    </div>
</section>
