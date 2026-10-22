{{-- Цены, вариант a: список строк «услуга — цена от» --}}
<section class="prices">
    <div class="container">
        <h2 class="section-title">Стоимость работ</h2>
        <ul class="price-list">
            @foreach($project->prices() as $price)
                <li class="price-row">
                    <span class="price-service">{{ $price['service'] }}</span>
                    <span class="price-value">{{ $project->formatPrice((int) $price['price_from']) }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
