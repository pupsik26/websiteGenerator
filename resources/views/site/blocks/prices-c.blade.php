{{-- Цены, вариант c (Pro): меню с отточием между услугой и ценой --}}
<section class="prices prices-menu">
    <div class="container">
        <div class="price-menu">
            <h2 class="section-title">Стоимость работ</h2>
            <ul class="price-menu-list">
                @foreach($project->prices() as $price)
                    <li class="price-menu-row">
                        <span class="price-menu-service">{{ $price['service'] }}</span>
                        <span class="price-menu-dots" aria-hidden="true"></span>
                        <span class="price-menu-value">{{ $project->formatPrice((int) $price['price_from']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
