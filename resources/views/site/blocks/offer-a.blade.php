{{-- Оффер для первого обращения (Pro): яркая плашка с кнопкой звонка --}}
@php $offer = $project->offer(); @endphp
<section class="offer">
    <div class="container">
        <div class="offer-card">
            <div>
                <h2 class="offer-title">{{ $offer['title'] }}</h2>
                <p>{{ $offer['text'] }}</p>
            </div>
            <a href="{{ $project->phone_url }}" class="btn btn-lg">
                {{ $project->ai_content['hero']['cta_button'] }}
            </a>
        </div>
    </div>
</section>
