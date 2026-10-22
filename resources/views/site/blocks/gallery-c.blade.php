{{-- Галерея, вариант c: карусель со scroll-snap, стрелками и точками (site.js); без JS это обычная горизонтальная прокрутка --}}
@use('App\Enums\SiteIcon')
<section class="gallery gallery-carousel" data-carousel aria-roledescription="карусель" aria-label="Примеры работ">
    <div class="container">
        <h2 class="section-title">Примеры работ</h2>
        <div class="carousel">
            <button type="button" class="carousel-btn carousel-prev" data-carousel-prev aria-label="Предыдущее фото" hidden>{!! SiteIcon::CHEVRON_LEFT->svg() !!}</button>
            <ul class="carousel-track" data-carousel-track tabindex="0" aria-label="Фото работ, листайте стрелками влево и вправо">
                @foreach($project->workPhotoUrls() as $url)
                    <li class="carousel-slide" role="group" aria-roledescription="слайд" aria-label="Фото {{ $loop->iteration }} из {{ $loop->count }}">
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="gallery-item">
                            <img src="{{ $url }}" alt="Пример работы {{ $loop->iteration }}" loading="lazy" draggable="false">
                        </a>
                    </li>
                @endforeach
            </ul>
            <button type="button" class="carousel-btn carousel-next" data-carousel-next aria-label="Следующее фото" hidden>{!! SiteIcon::CHEVRON_RIGHT->svg() !!}</button>
        </div>
        <div class="carousel-dots" data-carousel-dots hidden></div>
    </div>
</section>
