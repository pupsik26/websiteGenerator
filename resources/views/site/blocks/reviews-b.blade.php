{{-- Отзывы, вариант b: крупные цитаты в одну колонку --}}
<section class="reviews reviews-quotes">
    <div class="container">
        <h2 class="section-title">Отзывы клиентов</h2>
        <div class="review-stack">
            @foreach($project->reviews() as $review)
                <figure class="review-quote">
                    <blockquote>{{ $review['text'] }}</blockquote>
                    <figcaption>{{ $review['author'] }}</figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
