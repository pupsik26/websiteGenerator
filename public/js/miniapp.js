document.addEventListener('DOMContentLoaded', () => {
    const tg = window.Telegram?.WebApp;
    if (!tg) return;

    tg.ready();
    tg.expand();

    const form = document.getElementById('createForm');
    const loader = document.getElementById('loader');
    const mainButton = tg.MainButton;

    if (!form || !loader) return;

    mainButton.setText('✨ Сгенерировать сайт');
    mainButton.show();

    async function handleSubmit() {
        const rawData = tg.initData;
        if (!rawData) {
            return tg.showAlert('Ошибка: перезапустите Mini App.');
        }

        const getVal = (name) => document.querySelector(`[name="${name}"]`)?.value || '';
        const data = {
            name_niche: getVal('name_niche'),
            services: getVal('services'),
            phone: getVal('phone'),
            city: getVal('city'),
            portfolio_link: getVal('portfolio_link'),
            messenger: getVal('messenger'),
            theme_preference: getVal('theme_preference') || 'midnight',
        };

        if (!data.name_niche || !data.services || !data.phone || !data.city) {
            return tg.showAlert('Пожалуйста, заполните все обязательные поля');
        }

        const user = tg.initDataUnsafe?.user;
        if (!user?.id) {
            return tg.showAlert('Ошибка: данные пользователя не найдены');
        }

        const payload = {
            ...data,
            telegram_user_id: parseInt(user.id),
            tg_user_data: {
                first_name: user.first_name || 'User',
                last_name: user.last_name || null,
                username: user.username || null,
            },
            init_data: rawData,
        };

        loader.style.display = 'flex';
        mainButton.showProgress();
        mainButton.setText('Создаем магию...');

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            const response = await fetch('/api/projects', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify(payload),
            });

            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Ошибка сервера');

            mainButton.hideProgress();
            tg.showAlert('✅ Заявка принята!\n\nСсылка на сайт придет в этот чат.');
            tg.close();
        } catch (error) {
            mainButton.hideProgress();
            loader.style.display = 'none';
            mainButton.setText('✨ Сгенерировать сайт');
            tg.showAlert('Ошибка: ' + error.message);
        }
    }

    mainButton.onClick(handleSubmit);
});
