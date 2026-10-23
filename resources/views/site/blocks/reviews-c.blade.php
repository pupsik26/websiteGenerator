{{-- Отзывы, вариант c (Pro): первый отзыв крупной цитатой, остальные в ряд под ним --}}
@php $reviews = $project->reviews(); @endphp
<section class="reviews reviews-spotlight">
    <div class="container">
        <h2 class="section-title">Отзывы клиентов</h2>
        <figure class="spotlight-quote">
            <span class="spotlight-mark" aria-hidden="true">“</span>
            <blockquote>{{ $reviews[0]['text'] }}</blockquote>
            <figcaption>{{ $reviews[0]['author'] }}</figcaption>
        </figure>
        @if(count($reviews) > 1)
            <div class="review-grid">
                @foreach(array_slice($reviews, 1) as $review)
                    <figure class="review-card">
                        <blockquote>{{ $review['text'] }}</blockquote>
                        <figcaption>
                            <span class="review-avatar">{{ mb_strtoupper(mb_substr($review['author'], 0, 1)) }}</span>
                            <span>{{ $review['author'] }}</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @endif
    </div>
</section>
