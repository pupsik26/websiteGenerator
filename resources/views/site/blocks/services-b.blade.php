{{-- Услуги, вариант b: список в две колонки --}}
@use('App\Enums\SiteIcon')
<section class="services services-list">
    <div class="container">
        <h2 class="section-title">Чем я могу быть полезен</h2>
        <ul class="service-rows">
            @foreach($project->visibleServices() as $service)
                <li class="service-row">
                    <span class="service-icon">{!! SiteIcon::fromServiceKey((string) ($service['icon'] ?? ''))->svg() !!}</span>
                    <div>
                        <h3>{{ $service['title'] }}</h3>
                        <p>{{ $service['description'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
