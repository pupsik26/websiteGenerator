{{-- Галерея, вариант b: колонки с исходными пропорциями --}}
<section class="gallery gallery-masonry">
    <div class="container">
        <h2 class="section-title">Примеры работ</h2>
        <div class="gallery-columns">
            @foreach($project->workPhotoUrls() as $url)
                <a href="{{ $url }}" target="_blank" rel="noopener" class="gallery-item">
                    <img src="{{ $url }}" alt="Пример работы {{ $loop->iteration }}" loading="lazy">
                </a>
            @endforeach
        </div>
    </div>
</section>
