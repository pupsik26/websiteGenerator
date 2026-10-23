{{-- Иллюстрация ниши (Pro): композиция из иконок пресета в цветах сайта; без пресета — из иконок услуг. Чисто декоративная --}}
@use('App\Enums\SiteIcon')
@php
    $illustrationIcons = $project->proDesignPreset()?->illustration
        ?: array_column(array_slice($project->visibleServices(), 0, 3), 'icon');
@endphp
<div class="illustration" aria-hidden="true">
    <span class="illustration-blob"></span>
    <span class="illustration-ring"></span>
    @foreach(array_slice($illustrationIcons, 0, 3) as $icon)
        <span class="illustration-tile illustration-tile-{{ $loop->iteration }}">{!! SiteIcon::fromServiceKey((string) $icon)->svg() !!}</span>
    @endforeach
</div>
