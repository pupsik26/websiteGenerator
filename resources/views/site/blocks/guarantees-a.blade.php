{{-- Гарантии (Pro): пункты от ИИ со значком щита --}}
@use('App\Enums\SiteIcon')
<section class="guarantees">
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['guarantees']['title'] ?? 'Мои гарантии' }}</h2>
        <ul class="guarantees-list">
            @foreach($project->guarantees() as $item)
                <li class="guarantee-item">
                    <span class="guarantee-icon">{!! SiteIcon::SHIELD_CHECK->svg() !!}</span>
                    <div>
                        <h3>{{ $item['title'] }}</h3>
                        <p>{{ $item['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
