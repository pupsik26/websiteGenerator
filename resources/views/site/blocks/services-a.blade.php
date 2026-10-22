{{-- Услуги, вариант a: сетка карточек --}}
@use('App\Enums\SiteIcon')
<section class="services">
    <div class="container">
        <h2 class="section-title">Чем я могу быть полезен</h2>
        <div class="services-grid">
            @foreach($project->visibleServices() as $service)
                <div class="service-card">
                    <span class="service-icon">{!! SiteIcon::fromServiceKey((string) ($service['icon'] ?? ''))->svg() !!}</span>
                    <h3>{{ $service['title'] }}</h3>
                    <p>{{ $service['description'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
