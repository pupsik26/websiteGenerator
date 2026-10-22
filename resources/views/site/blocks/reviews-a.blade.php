{{-- Отзывы, вариант a: сетка карточек --}}
<section class="reviews">
    <div class="container">
        <h2 class="section-title">Отзывы клиентов</h2>
        <div class="review-grid">
            @foreach($project->reviews() as $review)
                <figure class="review-card">
                    <blockquote>{{ $review['text'] }}</blockquote>
                    <figcaption>
                        <span class="review-avatar">{{ mb_strtoupper(mb_substr($review['author'], 0, 1)) }}</span>
                        <span>{{ $review['author'] }}</span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
