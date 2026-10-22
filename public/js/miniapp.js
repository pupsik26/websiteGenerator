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

    // ---- Расширенные данные платных уровней ----
    const extra = document.getElementById('extraFields');
    const themeSelector = document.getElementById('themeSelector');
    const priceRows = document.getElementById('priceRows');
    const reviewRows = document.getElementById('reviewRows');
    const addPriceButton = document.getElementById('addPrice');
    const addReviewButton = document.getElementById('addReview');

    // Уровень пользователя и лимиты; до ответа сервера считаем, что платных полей нет
    let settings = null;

    const makeInput = (attrs) => {
        const input = document.createElement('input');
        Object.entries(attrs).forEach(([key, value]) => input.setAttribute(key, value));
        return input;
    };

    function updateAddButtons() {
        addPriceButton.hidden = priceRows.children.length >= (settings?.max_prices ?? 6);
        addReviewButton.hidden = reviewRows.children.length >= (settings?.max_reviews ?? 3);
    }

    const addRow = (container, fields, maxRows) => {
        if (container.children.length >= maxRows) return;

        const row = document.createElement('div');
        row.className = 'row-item';
        fields.forEach((field) => row.append(field));

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'remove-row';
        remove.setAttribute('aria-label', 'Удалить');
        remove.textContent = '×';
        remove.addEventListener('click', () => {
            row.remove();
            updateAddButtons();
        });
        row.append(remove);

        container.append(row);
        updateAddButtons();
    };

    const addPriceRow = () => addRow(priceRows, [
        makeInput({ type: 'text', 'data-field': 'service', maxlength: '100', placeholder: 'Услуга' }),
        makeInput({ type: 'number', 'data-field': 'price_from', min: '0', inputmode: 'numeric', placeholder: 'Цена от, ₽' }),
    ], settings?.max_prices ?? 6);

    const addReviewRow = () => {
        const text = document.createElement('textarea');
        text.setAttribute('data-field', 'text');
        text.setAttribute('maxlength', '500');
        text.setAttribute('rows', '3');
        text.setAttribute('placeholder', 'Текст отзыва');

        addRow(reviewRows, [
            makeInput({ type: 'text', 'data-field': 'author', maxlength: '60', placeholder: 'Имя клиента' }),
            text,
        ], settings?.max_reviews ?? 3);
    };

    addPriceButton.addEventListener('click', addPriceRow);
    addReviewButton.addEventListener('click', addReviewRow);

    // Темы по уровню; для сложного уровня добавляется «ИИ подберёт»
    const renderThemes = (themes, withAi) => {
        const previous = form.querySelector('[name="theme_preference"]:checked')?.value;
        const options = themes.map((theme) => ({ ...theme }));

        if (withAi) {
            options.push({
                value: 'ai',
                label: 'ИИ подберёт',
                gradient: 'linear-gradient(135deg, #3b82f6 0%, #a855f7 50%, #f97316 100%)',
            });
        }

        themeSelector.replaceChildren(...options.map((theme, index) => {
            const label = document.createElement('label');
            label.className = 'theme-option';

            const input = makeInput({ type: 'radio', name: 'theme_preference', value: theme.value });
            input.checked = options.some((option) => option.value === previous) ? theme.value === previous : index === 0;

            const preview = document.createElement('div');
            preview.className = 'theme-preview';
            preview.style.background = theme.gradient;

            const name = document.createElement('span');
            name.className = 'theme-name';
            name.textContent = theme.label;

            preview.append(name);
            label.append(input, preview);

            return label;
        }));
    };

    const applySettings = (loaded) => {
        settings = loaded;

        renderThemes(loaded.themes, loaded.ai_theme);

        const features = {
            experience: loaded.experience,
            prices: loaded.prices,
            reviews: loaded.reviews,
            coverage: loaded.coverage,
            photos: loaded.photos,
        };

        let anyFeature = false;
        extra.querySelectorAll('[data-feature]').forEach((block) => {
            const enabled = Boolean(features[block.dataset.feature]);
            block.hidden = !enabled;
            anyFeature = anyFeature || enabled;
        });

        if (!anyFeature) return;

        document.getElementById('tierBadge').textContent = 'Уровень: ' + loaded.tier_label;
        document.getElementById('workPhotosLimit').textContent = 'до ' + loaded.max_work_photos;
        document.getElementById('photoSizeLimit').textContent = String(Math.floor(loaded.max_photo_kb / 1024));
        extra.hidden = false;
        updateAddButtons();
    };

    // Не получилось загрузить уровень: форма остаётся простой, создать сайт всё равно можно
    fetch('/api/form-settings', {
        headers: { 'Accept': 'application/json', 'X-Telegram-Init-Data': tg.initData },
    })
        .then((response) => (response.ok ? response.json() : null))
        .then((loaded) => {
            if (loaded) applySettings(loaded);
        })
        .catch(() => {});

    // Строки цен и отзывов уходят как prices[0][service]; полностью пустые строки пропускаются
    const collectRows = (container, prefix, fieldNames, body) => {
        let index = 0;
        container.querySelectorAll('.row-item').forEach((row) => {
            const values = fieldNames.map((name) => row.querySelector(`[data-field="${name}"]`).value.trim());
            if (values.every((value) => value === '')) return;
            fieldNames.forEach((name, i) => body.append(`${prefix}[${index}][${name}]`, values[i]));
            index++;
        });
    };

    // Ограничения на фото проверяем до отправки, чтобы не грузить файлы впустую
    const checkPhotos = (files) => {
        const maxBytes = (settings?.max_photo_kb ?? 8192) * 1024;
        const tooBig = files.find((file) => file.size > maxBytes);
        if (tooBig) {
            return `Фото «${tooBig.name}» больше ${Math.floor(maxBytes / 1048576)} МБ`;
        }
        if (files.length > (settings?.max_work_photos ?? 0)) {
            return `Можно загрузить не больше ${settings.max_work_photos} фото работ`;
        }
        return null;
    };

    const buildBody = (data) => {
        const body = new FormData();
        Object.entries(data).forEach(([key, value]) => {
            if (value !== null && value !== '') body.append(key, value);
        });

        if (!settings) return body;

        if (settings.experience) {
            const years = getVal('experience_years');
            if (years !== '') body.append('experience_years', years);
        }
        if (settings.prices) collectRows(priceRows, 'prices', ['service', 'price_from'], body);
        if (settings.reviews) collectRows(reviewRows, 'reviews', ['author', 'text'], body);
        if (settings.coverage) {
            ['work_schedule', 'service_area'].forEach((name) => {
                const value = getVal(name);
                if (value !== '') body.append(name, value);
            });
        }
        if (settings.photos) {
            const master = form.querySelector('[name="master_photo"]').files[0];
            if (master) body.append('master_photo', master);
            Array.from(form.querySelector('[name="work_photos"]').files).forEach((file) => body.append('work_photos[]', file));
        }

        return body;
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

        if (settings?.photos) {
            const photoError = checkPhotos(Array.from(form.querySelector('[name="work_photos"]').files));
            if (photoError) {
                tg.showAlert(photoError);
                return;
            }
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
                // Content-Type с boundary браузер выставляет сам (multipart/form-data)
                headers: {
                    'Accept': 'application/json',
                    'X-Telegram-Init-Data': tg.initData,
                },
                body: buildBody(data),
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
