{{-- Почему выбирают меня (Pro): аргументы от ИИ в сетке с номерами --}}
<section class="advantages">
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['advantages']['title'] ?? 'Почему выбирают меня' }}</h2>
        <ul class="advantages-grid">
            @foreach($project->advantages() as $item)
                <li class="advantage-card">
                    <span class="advantage-num">{{ $loop->iteration }}</span>
                    <h3>{{ $item['title'] }}</h3>
                    <p>{{ $item['text'] }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
