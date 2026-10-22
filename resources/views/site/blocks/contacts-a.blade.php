{{-- Контакты --}}
@use('App\Enums\SiteIcon')
<section class="contacts">
    <div class="container">
        <h2 class="section-title">Свяжитесь со мной</h2>
        <p class="contacts-lead">Готов обсудить ваш проект и ответить на любые вопросы</p>

        <div class="contacts-grid">
            <a href="{{ $project->phone_url }}" class="contact-pill">
                {!! SiteIcon::PHONE->svg() !!}<span>{{ $project->raw_data['phone'] }}</span>
            </a>

            @if(!empty($project->raw_data['messenger']))
                @if($project->messenger_url)
                    <a href="{{ $project->messenger_url }}" class="contact-pill" target="_blank" rel="noopener noreferrer">
                        {!! SiteIcon::MESSAGE_CIRCLE->svg() !!}<span>{{ $project->raw_data['messenger'] }}</span>
                    </a>
                @else
                    <div class="contact-pill contact-static">
                        {!! SiteIcon::MESSAGE_CIRCLE->svg() !!}<span>{{ $project->raw_data['messenger'] }}</span>
                    </div>
                @endif
            @endif

            @if(!empty($project->raw_data['portfolio_link']))
                <a href="{{ $project->raw_data['portfolio_link'] }}" class="contact-pill contact-pill-accent" target="_blank" rel="noopener noreferrer">
                    {!! SiteIcon::FOLDER->svg() !!}<span>Смотреть примеры работ</span>
                </a>
            @endif

            <div class="contact-pill contact-static">
                {!! SiteIcon::MAP_PIN->svg() !!}<span>{{ $project->raw_data['city'] }}</span>
            </div>
        </div>
    </div>
</section>
