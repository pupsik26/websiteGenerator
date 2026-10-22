{{-- Как я работаю, вариант a: шаги в сетке --}}
<section class="process">
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['process']['title'] ?? 'Как я работаю' }}</h2>
        <ol class="process-grid">
            @foreach($project->processSteps() as $step)
                <li class="process-card">
                    <span class="process-num">{{ $loop->iteration }}</span>
                    <h3>{{ $step['title'] }}</h3>
                    <p>{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
