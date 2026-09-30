<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Создать сайт</title>
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: var(--tg-theme-bg-color, #ffffff);
            color: var(--tg-theme-text-color, #000000);
            padding: 24px 20px;
            margin: 0;
        }
        .header { text-align: center; margin-bottom: 28px; }
        .header h2 { font-size: 1.5rem; margin-bottom: 8px; font-weight: 700; }
        .header p { font-size: 0.95rem; color: var(--tg-theme-hint-color, #888); margin: 0; }

        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 0.9rem; color: var(--tg-theme-hint-color, #888); }
        input, textarea {
            width: 100%; padding: 14px; border: 1px solid var(--tg-theme-hint-color, #e0e0e0);
            border-radius: 14px; font-size: 16px; background-color: var(--tg-theme-secondary-bg-color, #f5f5f5);
            color: var(--tg-theme-text-color, #000); box-sizing: border-box; outline: none; transition: border-color 0.2s;
        }
        input:focus, textarea:focus { border-color: var(--tg-theme-button-color, #3390ec); }

        .loader-overlay {
            display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: var(--tg-theme-bg-color, #ffffff); z-index: 100;
            flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 20px;
        }
        .spinner {
            width: 48px; height: 48px; border: 4px solid var(--tg-theme-hint-color, #e0e0e0);
            border-top: 4px solid var(--tg-theme-button-color, #3390ec); border-radius: 50%;
            animation: spin 1s linear infinite; margin-bottom: 20px;
        }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .loader-text { font-size: 1.1rem; font-weight: 600; margin-bottom: 8px; }
        .loader-subtext { font-size: 0.9rem; color: var(--tg-theme-hint-color, #888); }
    </style>
</head>
<body>
<div class="header">
    <h2>🚀 Создаем ваш сайт</h2>
    <p>Заполните данные, и нейросеть напишет продающие тексты</p>
</div>

<form id="createForm">
    <div class="form-group">
        <label>Ваше имя и сфера деятельности *</label>
        <input type="text" name="name_niche" placeholder="Иван, ремонт стиральных машин" required>
    </div>
    <div class="form-group">
        <label>4 ключевые услуги (через запятую) *</label>
        <textarea name="services" rows="3" placeholder="Замена подшипника, устранение течи, чистка фильтра, установка" required></textarea>
    </div>
    <div class="form-group">
        <label>Ссылка на примеры работ / Портфолио</label>
        <input type="url" name="portfolio_link" placeholder="https://instagram.com/... или ссылка на фото">
    </div>
    <div class="form-group">
        <label>Телефон для связи *</label>
        <input type="tel" name="phone" placeholder="+79991234567" required>
    </div>
    <div class="form-group">
        <label>Telegram или WhatsApp (необязательно)</label>
        <input type="text" name="messenger" placeholder="@username или +79991234567">
    </div>
    <div class="form-group">
        <label>Город *</label>
        <input type="text" name="city" placeholder="Москва" required>
    </div>
</form>

<!-- Красивый экран загрузки -->
<div class="loader-overlay" id="loader">
    <div class="spinner"></div>
    <div class="loader-text">Отправляем данные нейросети...</div>
    <div class="loader-subtext">Это займет пару секунд</div>
</div>

<script>
    const tg = window.Telegram.WebApp;
    tg.ready();
    tg.expand();

    tg.MainButton.setText('✨ Сгенерировать сайт');
    tg.MainButton.show();
    tg.MainButton.enable();

    tg.MainButton.onClick(() => {
        const form = document.getElementById('createForm');
        const formData = new FormData(form);
        const data = Object.fromEntries(formData);

        if (!data.name_niche || !data.services || !data.phone || !data.city) {
            tg.showAlert('Пожалуйста, заполните все обязательные поля (со звездочкой)');
            return;
        }

        const tgUser = tg.initDataUnsafe?.user;
        if (tgUser && tgUser.id) {
            data.telegram_user_id = parseInt(tgUser.id);
            data.tg_user_data = {
                first_name: tgUser.first_name || 'Пользователь',
                last_name: tgUser.last_name || null,
                username: tgUser.username || null
            };
        } else {
            tg.showAlert('Ошибка: перезапустите бота и попробуйте снова.');
            return;
        }

        // Показываем красивый лоадер
        document.getElementById('loader').style.display = 'flex';
        tg.MainButton.showProgress();
        tg.MainButton.setText('Создаем магию...');

        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        fetch('/api/projects', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify(data),
        })
            .then(async response => {
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Ошибка сервера');
                return result;
            })
            .then(result => {
                tg.MainButton.hideProgress();
                // ✅ ГЛАВНОЕ ИЗМЕНЕНИЕ: Четкое сообщение о фоновой работе
                tg.showAlert('✅ Заявка принята!\n\nНейросеть уже создает ваш уникальный сайт. Это займет около минуты.\n\nМы пришлем готовую ссылку прямо в этот чат!');
                tg.close();
            })
            .catch(error => {
                tg.MainButton.hideProgress();
                document.getElementById('loader').style.display = 'none';
                tg.MainButton.setText('✨ Сгенерировать сайт');
                tg.showAlert('Ошибка: ' + error.message);
            });
    });
</script>
</body>
</html>
