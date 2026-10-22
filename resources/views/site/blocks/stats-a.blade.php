{{-- Счётчики: стаж и цифры из формы; на странице сразу итоговые числа, анимацию счёта добавляет site.js --}}
<section class="stats" aria-label="Цифры">
    <div class="container">
        <ul class="stats-grid">
            @foreach($project->statsItems() as $item)
                <li class="stat">
                    <span class="stat-value" data-count-to="{{ $item['value'] }}">{{ number_format($item['value'], 0, ',', "\u{00A0}") }}</span>
                    <span class="stat-label">{{ $item['label'] }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
