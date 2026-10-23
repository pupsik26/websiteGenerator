{{-- О себе, вариант c (Pro): письмо от мастера с подписью; фото мастера в углу, если есть --}}
@php
    $photo = $project->masterPhotoUrl();
    $experience = $project->experienceLabel();
@endphp
<section class="about about-letter">
    <div class="container">
        <article class="letter">
            @if($photo)
                <img src="{{ $photo }}" alt="{{ $project->displayName() }}" class="letter-photo" width="96" height="96" loading="lazy">
            @endif
            <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
            <p>{{ $project->ai_content['about']['text'] }}</p>
            <p class="letter-sign">
                <span class="letter-name">{{ $project->ownerName() }}</span>
                @if($experience)
                    <span class="letter-fact">{{ $experience }} опыта</span>
                @endif
            </p>
        </article>
    </div>
</section>
