{{-- Шапка тарифа Pro: монограмма, имя и кнопка звонка; закреплена сверху при прокрутке --}}
@use('App\Enums\SiteIcon')
<header class="pro-header">
    <div class="container pro-header-inner">
        <span class="pro-header-brand">
            <span class="monogram" aria-hidden="true">{{ $project->monogram() }}</span>
            <span class="pro-header-name">{{ $project->ownerName() ?: $project->displayName() }}</span>
        </span>
        <a href="{{ $project->phone_url }}" class="pro-header-call">
            {!! SiteIcon::PHONE->svg() !!}<span>{{ $project->raw_data['phone'] ?? 'Позвонить' }}</span>
        </a>
    </div>
</header>
