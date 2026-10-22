{{-- О себе, вариант a: по центру; фото мастера и стаж, если есть --}}
@php
    $photo = $project->masterPhotoUrl();
    $experience = $project->experienceLabel();
@endphp
<section class="about">
    <div class="container about-content">
        @if($photo)
            <img src="{{ $photo }}" alt="{{ $project->raw_data['name_niche'] }}" class="about-avatar" width="120" height="120" loading="lazy">
        @endif
        <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
        <p>{{ $project->ai_content['about']['text'] }}</p>
        @if($experience)
            <p class="about-fact">Опыт работы: <strong>{{ $experience }}</strong></p>
        @endif
    </div>
</section>
