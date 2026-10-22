{{-- Как я работаю, вариант b: вертикальная линия шагов --}}
<section class="process process-timeline">
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['process']['title'] ?? 'Как я работаю' }}</h2>
        <ol class="timeline">
            @foreach($project->processSteps() as $step)
                <li class="timeline-item">
                    <span class="process-num">{{ $loop->iteration }}</span>
                    <div>
                        <h3>{{ $step['title'] }}</h3>
                        <p>{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>
