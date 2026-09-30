/**
 * Telegram Mini App - Создание сайта
 */

document.addEventListener('DOMContentLoaded', () => {
    // Инициализация Telegram WebApp
    const tg = window.Telegram?.WebApp;

    if (!tg) {
        console.error('Telegram WebApp не доступен');
        return;
    }

    tg.ready();
    tg.expand();

    // Элементы DOM
    const form = document.getElementById('createForm');
    const loader = document.getElementById('loader');
    const mainButton = tg.MainButton;

    if (!form || !loader) {
        console.error('Не найдены необходимые элементы формы');
        return;
    }

    // Настройка главной кнопки
    mainButton.setText('✨ Сгенерировать сайт');
    mainButton.show();
    mainButton.enable();

    /**
     * Валидация формы
     */
    function validateForm(data) {
        const requiredFields = ['name_niche', 'services', 'phone', 'city'];
        const missingFields = requiredFields.filter(field => !data[field]);

        if (missingFields.length > 0) {
            tg.showAlert('Пожалуйста, заполните все обязательные поля (со звездочкой)');
            return false;
        }
        return true;
    }

    /**
     * Получение данных пользователя Telegram
     */
    function getTelegramUserData() {
        const tgUser = tg.initDataUnsafe?.user;

        if (!tgUser || !tgUser.id) {
            tg.showAlert('Ошибка: перезапустите бота и попробуйте снова.');
            return null;
        }

        return {
            telegram_user_id: parseInt(tgUser.id),
            tg_user_data: {
                first_name: tgUser.first_name || 'Пользователь',
                last_name: tgUser.last_name || null,
                username: tgUser.username || null
            }
        };
    }

    /**
     * Отправка данных на сервер
     */
    async function submitProject(data) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        if (!csrfToken) {
            throw new Error('CSRF токен не найден');
        }

        const response = await fetch('/api/projects', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(data),
        });

        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.message || 'Ошибка сервера');
        }

        return result;
    }

    /**
     * Обработчик отправки формы
     */
    async function handleSubmit() {
        const formData = new FormData(form);
        const data = Object.fromEntries(formData);

        // Валидация
        if (!validateForm(data)) {
            return;
        }

        // Данные пользователя Telegram
        const userData = getTelegramUserData();
        if (!userData) {
            return;
        }

        // Объединяем данные
        const requestData = {
            ...data,
            ...userData
        };

        // Показываем лоадер
        loader.style.display = 'flex';
        mainButton.showProgress();
        mainButton.setText('Создаем магию...');

        try {
            await submitProject(requestData);

            // Успех
            mainButton.hideProgress();
            tg.showAlert('✅ Заявка принята!\n\nНейросеть уже создает ваш уникальный сайт. Это займет около минуты.\n\nМы пришлем готовую ссылку прямо в этот чат!');
            tg.close();
        } catch (error) {
            // Ошибка
            mainButton.hideProgress();
            loader.style.display = 'none';
            mainButton.setText('✨ Сгенерировать сайт');
            tg.showAlert('Ошибка: ' + error.message);
        }
    }

    // Привязываем обработчик
    mainButton.onClick(handleSubmit);
});
