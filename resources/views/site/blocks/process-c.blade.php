{{-- Как я работаю, вариант c (Pro): шаги в ряд с крупными номерами и соединительной линией --}}
<section class="process process-steps">
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['process']['title'] ?? 'Как я работаю' }}</h2>
        <ol class="steps-row">
            @foreach($project->processSteps() as $step)
                <li class="steps-item">
                    <span class="steps-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <h3>{{ $step['title'] }}</h3>
                    <p>{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
