{{-- Цены, вариант b: карточки --}}
<section class="prices">
    <div class="container">
        <h2 class="section-title">Стоимость работ</h2>
        <div class="price-grid">
            @foreach($project->prices() as $price)
                <div class="price-card">
                    <h3>{{ $price['service'] }}</h3>
                    <p class="price-value">{{ $project->formatPrice((int) $price['price_from']) }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
