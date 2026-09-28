<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Создать сайт</title>
    <!-- Официальный скрипт Telegram Web App -->
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--tg-theme-bg-color, #ffffff);
            color: var(--tg-theme-text-color, #000000);
            padding: 20px;
            margin: 0;
            box-sizing: border-box;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 14px;
            color: var(--tg-theme-hint-color, #888888);
        }
        input, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--tg-theme-hint-color, #cccccc);
            border-radius: 12px;
            font-size: 16px;
            background-color: var(--tg-theme-secondary-bg-color, #f0f0f0);
            color: var(--tg-theme-text-color, #000000);
            box-sizing: border-box;
            outline: none;
        }
        input:focus, textarea:focus {
            border-color: var(--tg-theme-button-color, #3390ec);
        }
        .loader {
            display: none;
            text-align: center;
            padding: 40px 20px;
        }
        .loader h3 {
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
<form id="createForm">
    <div class="form-group">
        <label>Имя и сфера деятельности *</label>
        <input type="text" name="name_niche" placeholder="Иван, ремонт стиральных машин" required>
    </div>

    <div class="form-group">
        <label>3 ключевые услуги (через запятую) *</label>
        <textarea name="services" rows="3" placeholder="Замена подшипника, устранение течи, чистка фильтра" required></textarea>
    </div>

    <div class="form-group">
        <label>Телефон для связи *</label>
        <input type="tel" name="phone" placeholder="+79991234567" required>
    </div>

    <div class="form-group">
        <label>WhatsApp / Telegram (необязательно)</label>
        <input type="text" name="messenger" placeholder="@username или +79991234567">
    </div>

    <div class="form-group">
        <label>Город *</label>
        <input type="text" name="city" placeholder="Москва" required>
    </div>
</form>

<div class="loader" id="loader">
    <h3>⏳ Генерируем ваш сайт...</h3>
    <p style="color: var(--tg-theme-hint-color);">Нейросеть пишет продающие тексты</p>
</div>

<script>
    // Инициализация Telegram Web App
    const tg = window.Telegram.WebApp;

    // Сообщаем Telegram, что приложение готово и его можно развернуть на весь экран
    tg.ready();
    tg.expand();

    // Настраиваем главную кнопку внизу экрана
    tg.MainButton.setText('🚀 Создать сайт');
    tg.MainButton.show();
    tg.MainButton.enable(); // Делаем активной

    // Обработчик нажатия на главную кнопку
    tg.MainButton.onClick(() => {
        const form = document.getElementById('createForm');
        const formData = new FormData(form);
        const data = Object.fromEntries(formData);

        // Простая валидация
        if (!data.name_niche || !data.services || !data.phone || !data.city) {
            tg.showAlert('Пожалуйста, заполните все обязательные поля (со звездочкой)');
            return;
        }

        // Блокируем кнопку и показываем лоадер
        tg.MainButton.showProgress();
        document.getElementById('createForm').style.display = 'none';
        document.getElementById('loader').style.display = 'block';

        // Отправляем данные на наш Laravel-бэкенд
        fetch('/api/projects', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify(data),
        })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    tg.MainButton.hideProgress();
                    tg.showAlert('✅ Отлично! Данные получены. Нейросеть уже создает ваш сайт. Вы получите уведомление в чате, когда всё будет готово!');
                    tg.close(); // Закрываем Mini App
                } else {
                    throw new Error(result.message || 'Ошибка сервера');
                }
            })
            .catch(error => {
                tg.MainButton.hideProgress();
                document.getElementById('createForm').style.display = 'block';
                document.getElementById('loader').style.display = 'none';
                tg.showAlert('Ошибка: ' + error.message);
            });
    });
</script>
</body>
</html>
