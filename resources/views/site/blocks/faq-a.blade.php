{{-- Частые вопросы: раскрывающийся список --}}
<section class="faq">
    <div class="container">
        <h2 class="section-title">Частые вопросы</h2>
        <div class="faq-list">
            @foreach($project->faq() as $item)
                <details class="faq-item">
                    <summary>{{ $item['question'] }}</summary>
                    <p>{{ $item['answer'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
