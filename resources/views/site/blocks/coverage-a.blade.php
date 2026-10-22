{{-- График работы и район выезда --}}
@use('App\Enums\SiteIcon')
<section class="coverage">
    <div class="container">
        <h2 class="section-title">Когда и где я работаю</h2>
        <div class="coverage-grid">
            @if(filled($project->raw_data['work_schedule'] ?? null))
                <div class="coverage-card">
                    <span class="service-icon">{!! SiteIcon::CLOCK->svg() !!}</span>
                    <h3>График работы</h3>
                    <p>{{ $project->raw_data['work_schedule'] }}</p>
                </div>
            @endif
            @if(filled($project->raw_data['service_area'] ?? null))
                <div class="coverage-card">
                    <span class="service-icon">{!! SiteIcon::MAP_PIN->svg() !!}</span>
                    <h3>Район выезда</h3>
                    <p>{{ $project->raw_data['service_area'] }}</p>
                </div>
            @endif
        </div>
    </div>
</section>
