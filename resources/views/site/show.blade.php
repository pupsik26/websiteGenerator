<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->raw_data['name_niche'] }} | Официальный сайт</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-color: {{ $project->theme->colors()['bg'] }};
            --text-color: {{ $project->theme->colors()['text'] }};
            --accent-color: {{ $project->theme->colors()['accent'] }};
            --card-bg: rgba(255, 255, 255, 0.03);
            --card-border: rgba(255, 255, 255, 0.08);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', -apple-system, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 0 24px;
        }

        /* Hero Section */
        .hero {
            text-align: center;
            padding: 100px 24px 80px;
            position: relative;
            overflow: hidden;
        }

        /* Декоративное свечение на фоне */
        .hero::before {
            content: '';
            position: absolute;
            top: -50%;
            left: 50%;
            transform: translateX(-50%);
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, var(--accent-color) 0%, transparent 70%);
            opacity: 0.15;
            z-index: -1;
            pointer-events: none;
        }

        .badge {
            display: inline-block;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid var(--card-border);
            color: var(--text-color);
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 24px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .hero h1 {
            font-size: clamp(2.5rem, 5vw, 4rem);
            font-weight: 800;
            line-height: 1.1;
            margin-bottom: 24px;
            letter-spacing: -0.02em;
        }

        .hero p {
            font-size: 1.25rem;
            opacity: 0.85;
            max-width: 650px;
            margin: 0 auto 40px;
            font-weight: 400;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background-color: var(--accent-color);
            color: #ffffff;
            padding: 18px 36px;
            border-radius: 16px;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 10px 30px -10px var(--accent-color);
        }
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 40px -10px var(--accent-color);
            filter: brightness(1.1);
        }

        /* Services Section */
        .services { padding: 80px 0; }
        .section-title {
            text-align: center;
            font-size: 2.25rem;
            font-weight: 700;
            margin-bottom: 48px;
            letter-spacing: -0.01em;
        }

        /* ✅ РЕШЕНИЕ ПРОБЛЕМЫ С 3 ПЛИТКАМИ: Идеальная сетка */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
        }

        .service-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            padding: 32px;
            border-radius: 24px;
            text-align: left;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        .service-card:hover {
            transform: translateY(-5px);
            border-color: var(--accent-color);
            background: rgba(255, 255, 255, 0.06);
        }
        .service-icon {
            font-size: 2.5rem;
            margin-bottom: 20px;
            display: block;
        }
        .service-card h3 {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 12px;
        }
        .service-card p {
            font-size: 1rem;
            opacity: 0.8;
            line-height: 1.6;
        }

        /* About Section */
        .about {
            padding: 80px 0;
            text-align: center;
            background: rgba(0,0,0,0.02); /* Легкое выделение блока */
        }
        .about-content {
            max-width: 700px;
            margin: 0 auto;
        }
        .about p {
            font-size: 1.15rem;
            opacity: 0.9;
            line-height: 1.8;
        }

        /* Contacts Section */
        .contacts { padding: 80px 0 100px; text-align: center; }
        .contacts-grid {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 16px;
            margin-top: 32px;
        }
        .contact-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            padding: 14px 24px;
            border-radius: 50px;
            color: var(--text-color);
            text-decoration: none;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.2s ease;
        }
        .contact-pill:hover {
            background: var(--accent-color);
            color: #ffffff;
            border-color: var(--accent-color);
        }

        /* Footer */
        .footer {
            text-align: center;
            padding: 40px 24px;
            font-size: 0.85rem;
            opacity: 0.5;
            border-top: 1px solid var(--card-border);
        }

        @media (max-width: 600px) {
            .hero { padding: 60px 20px; }
            .hero h1 { font-size: 2.2rem; }
            .services-grid { grid-template-columns: 1fr; } /* На мобильном 1 колонка */
        }
    </style>

    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script>
        if (window.Telegram && window.Telegram.WebApp) {
            window.Telegram.WebApp.ready();
            window.Telegram.WebApp.expand();
        }
    </script>
</head>
<body>

<!-- Hero Block -->
<section class="hero">
    <div class="container">
        <!-- ✅ БЕЙДЖ С ИМЕНЕМ И НИШЕЙ -->
        <div class="badge">
            👤 {{ $project->raw_data['name_niche'] }}
        </div>

        <h1>{{ $project->ai_content['hero']['headline'] }}</h1>
        <p>{{ $project->ai_content['hero']['subheadline'] }}</p>

        <a href="tel:{{ $project->raw_data['phone'] }}" class="btn">
            {{ $project->ai_content['hero']['cta_button'] }}
        </a>
    </div>
</section>

<!-- Services Block -->
<section class="services">
    <div class="container">
        <h2 class="section-title">Чем я могу быть полезен</h2>
        <div class="services-grid">
            @foreach($project->ai_content['services'] as $service)
                <div class="service-card">
                    <span class="service-icon">{{ $service['icon'] }}</span>
                    <h3>{{ $service['title'] }}</h3>
                    <p>{{ $service['description'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- About Block -->
<section class="about">
    <div class="container about-content">
        <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
        <p>{{ $project->ai_content['about']['text'] }}</p>
    </div>
</section>

<!-- Contacts Block -->
<!-- Contacts Block -->
<section class="contacts">
    <div class="container">
        <h2 class="section-title">Свяжитесь со мной</h2>
        <p style="opacity: 0.7; margin-bottom: 32px;">Готов обсудить ваш проект и ответить на любые вопросы</p>

        <div class="contacts-grid">
            <a href="tel:{{ $project->raw_data['phone'] }}" class="contact-pill">
                📞 {{ $project->raw_data['phone'] }}
            </a>

            {{-- ✅ УСЛОВНОЕ ОТОБРАЖЕНИЕ: Если мессенджер указан --}}
            @if(!empty($project->raw_data['messenger']))
                <a href="https://t.me/{{ str_replace('@', '', $project->raw_data['messenger']) }}" class="contact-pill" target="_blank">
                    ✈️ {{ $project->raw_data['messenger'] }}
                </a>
            @endif

            {{-- ✅ НОВЫЙ БЛОК: Если есть ссылка на портфолио --}}
            @if(!empty($project->raw_data['portfolio_link']))
                <a href="{{ $project->raw_data['portfolio_link'] }}" class="contact-pill" target="_blank" style="background: var(--accent-color); color: #fff; border-color: var(--accent-color);">
                    📂 Смотреть примеры работ
                </a>
            @endif

            <div class="contact-pill" style="cursor: default; opacity: 0.8;">
                📍 {{ $project->raw_data['city'] }}
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="footer">
    <div class="container">
        <p>Создано с помощью AI-генератора сайтов</p>
        @if(!$project->is_premium)
            <p style="margin-top: 12px;">
                <a href="#" style="color: var(--accent-color); text-decoration: none; font-weight: 600;">Убрать водяной знак (Premium)</a>
            </p>
        @endif
    </div>
</footer>

</body>
</html>
