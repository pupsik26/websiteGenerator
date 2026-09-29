<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->raw_data['name_niche'] }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;900&display=swap" rel="stylesheet">

    <style>
        /* 🎨 Магия Enum: цвета подставляются динамически из БД */
        :root {
            --bg-color: {{ $project->theme->colors()['bg'] }};
            --text-color: {{ $project->theme->colors()['text'] }};
            --accent-color: {{ $project->theme->colors()['accent'] }};
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
            transition: background-color 0.3s, color 0.3s;
        }

        .container { max-width: 800px; margin: 0 auto; padding: 0 20px; }

        /* Hero Section */
        .hero { text-align: center; padding: 80px 20px; }
        .hero h1 { font-size: 2.5rem; font-weight: 900; margin-bottom: 16px; line-height: 1.2; }
        .hero p { font-size: 1.2rem; opacity: 0.9; margin-bottom: 32px; max-width: 600px; margin: 0 auto 32px; }

        .btn {
            display: inline-block;
            background-color: var(--accent-color);
            color: #ffffff;
            padding: 16px 32px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.1rem;
            transition: transform 0.2s, opacity 0.2s;
        }
        .btn:hover { transform: translateY(-2px); opacity: 0.9; }

        /* Services Section */
        .services { padding: 60px 0; }
        .section-title { text-align: center; font-size: 2rem; font-weight: 700; margin-bottom: 40px; }

        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 24px;
        }
        .service-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 24px;
            border-radius: 16px;
            text-align: center;
        }
        .service-icon { font-size: 2.5rem; margin-bottom: 16px; display: block; }
        .service-card h3 { font-size: 1.2rem; margin-bottom: 8px; }
        .service-card p { font-size: 0.95rem; opacity: 0.8; }

        /* About Section */
        .about { padding: 60px 0; text-align: center; }
        .about p { max-width: 600px; margin: 0 auto; font-size: 1.1rem; opacity: 0.9; }

        /* Contacts Section */
        .contacts { padding: 60px 0 80px; text-align: center; }
        .contact-link {
            display: inline-block;
            margin: 8px 12px;
            color: var(--accent-color);
            text-decoration: none;
            font-weight: 600;
            font-size: 1.1rem;
            border-bottom: 2px solid transparent;
            transition: border-color 0.2s;
        }
        .contact-link:hover { border-bottom-color: var(--accent-color); }

        /* Footer */
        .footer {
            text-align: center;
            padding: 24px;
            font-size: 0.85rem;
            opacity: 0.6;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        @media (max-width: 600px) {
            .hero h1 { font-size: 2rem; }
            .hero { padding: 60px 20px; }
        }
    </style>
    <!-- Подключаем скрипт Telegram Web App, чтобы сайт знал, что открыт внутри Telegram -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script>
        // Сообщаем Telegram, что можно развернуть на весь экран и подстроить цвета
        window.Telegram.WebApp.ready();
        window.Telegram.WebApp.expand();
    </script>
</head>
<body>

<!-- Hero Block -->
<section class="hero">
    <div class="container">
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
        <h2 class="section-title">Мои услуги</h2>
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
    <div class="container">
        <h2 class="section-title">{{ $project->ai_content['about']['title'] }}</h2>
        <p>{{ $project->ai_content['about']['text'] }}</p>
    </div>
</section>

<!-- Contacts Block -->
<section class="contacts">
    <div class="container">
        <h2 class="section-title">Свяжитесь со мной</h2>
        <a href="tel:{{ $project->raw_data['phone'] }}" class="contact-link">
            📞 {{ $project->raw_data['phone'] }}
        </a>
        @if(!empty($project->raw_data['messenger']))
            <a href="https://t.me/{{ str_replace('@', '', $project->raw_data['messenger']) }}" class="contact-link" target="_blank">
                ✈️ {{ $project->raw_data['messenger'] }}
            </a>
        @endif
        <p style="margin-top: 24px; opacity: 0.7;">📍 {{ $project->raw_data['city'] }}</p>
    </div>
</section>

<!-- Footer -->
<footer class="footer">
    <div class="container">
        <p>Создано с помощью AI-генератора сайтов</p>
        @if(!$project->is_premium)
            <p style="margin-top: 8px; font-size: 0.75rem;">
                <a href="#" style="color: var(--accent-color); text-decoration: none;">Убрать этот текст (Premium)</a>
            </p>
        @endif
    </div>
</footer>

</body>
</html>
