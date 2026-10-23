{{-- Услуги, вариант c (Pro): плитки разного размера, первая услуга — крупная акцентная --}}
@use('App\Enums\SiteIcon')
<section class="services services-bento">
    <div class="container">
        <h2 class="section-title">Чем я могу быть полезен</h2>
        <div class="bento-grid">
            @foreach($project->visibleServices() as $service)
                <div class="bento-card {{ $loop->first ? 'bento-card-main' : '' }}">
                    <span class="service-icon">{!! SiteIcon::fromServiceKey((string) ($service['icon'] ?? ''))->svg() !!}</span>
                    <h3>{{ $service['title'] }}</h3>
                    <p>{{ $service['description'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
