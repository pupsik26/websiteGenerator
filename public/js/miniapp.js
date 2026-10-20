document.addEventListener('DOMContentLoaded', () => {
    const tg = window.Telegram?.WebApp;
    const form = document.getElementById('createForm');
    const loader = document.getElementById('loader');

    if (!form || !loader) return;

    // Страницу открыли не из Telegram — объясняем, а не показываем молча пустую форму
    if (!tg || !tg.initData) {
        const notice = document.createElement('p');
        notice.style.cssText = 'padding:12px;margin-bottom:16px;border-radius:8px;background:#fef3c7;color:#92400e;';
        notice.textContent = 'Откройте эту страницу через бота в Telegram, чтобы создать сайт.';
        form.prepend(notice);
        return;
    }

    tg.ready();
    tg.expand();

    const mainButton = tg.MainButton;
    const defaultButtonText = '✨ Сгенерировать сайт';

    mainButton.setText(defaultButtonText);
    mainButton.show();

    let isSubmitting = false;

    const getVal = (name) => {
        const checked = form.querySelector(`[name="${name}"]:checked`);
        if (checked) return checked.value;
        return form.querySelector(`[name="${name}"]`)?.value.trim() || '';
    };

    // Собираем ошибки валидации Laravel (422) в читаемый текст
    const formatErrors = (result) => {
        if (result?.errors) {
            return Object.values(result.errors).flat().join('\n');
        }
        return result?.message || 'Ошибка сервера';
    };

    const resetButton = () => {
        isSubmitting = false;
        mainButton.hideProgress();
        mainButton.setText(defaultButtonText);
        loader.style.display = 'none';
    };

    async function handleSubmit() {
        if (isSubmitting) return;

        const data = {
            name_niche: getVal('name_niche'),
            services: getVal('services'),
            phone: getVal('phone'),
            city: getVal('city'),
            portfolio_link: getVal('portfolio_link') || null,
            messenger: getVal('messenger') || null,
            theme_preference: getVal('theme_preference') || 'midnight',
        };

        if (!data.name_niche || !data.services || !data.phone || !data.city) {
            tg.showAlert('Пожалуйста, заполните все обязательные поля');
            return;
        }

        isSubmitting = true;
        loader.style.display = 'flex';
        mainButton.showProgress();
        mainButton.setText('Создаем магию...');

        try {
            // Пользователь определяется на сервере по подписанному initData,
            // поэтому ID пользователя в теле запроса не передаём.
            const response = await fetch('/api/projects', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Telegram-Init-Data': tg.initData,
                },
                body: JSON.stringify(data),
            });

            const result = await response.json().catch(() => ({}));

            if (response.status === 429) {
                throw new Error('Слишком много заявок. Попробуйте через минуту.');
            }
            if (!response.ok) {
                throw new Error(formatErrors(result));
            }

            mainButton.hideProgress();
            // Закрываем Mini App только после того, как пользователь прочитал сообщение
            tg.showAlert('✅ Заявка принята!\n\nСсылка на сайт придет в этот чат.', () => tg.close());
        } catch (error) {
            resetButton();
            tg.showAlert('Ошибка: ' + error.message);
        }
    }

    mainButton.onClick(handleSubmit);
});
