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

    // ---- Вкладки и профиль ----
    const tabs = document.getElementById('tabs');
    const createView = document.getElementById('createView');
    const profileView = document.getElementById('profileView');
    const profileSummary = document.getElementById('profileSummary');
    const siteList = document.getElementById('siteList');
    const POLL_INTERVAL_MS = 4000;

    let activeTab = 'create';
    let pollTimer = null;
    let profileLoaded = false;
    let hasGenerating = false;
    let currentTier = null;

    const authHeaders = { 'Accept': 'application/json', 'X-Telegram-Init-Data': tg.initData };

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const formatDate = (iso) => new Date(iso).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' });

    const renderSummary = (profile) => {
        const head = el('div', 'summary-head');
        head.append(el('span', 'summary-title', 'Ваш уровень'), el('span', 'tier-badge', profile.tier_label));

        const lines = [
            el('p', 'summary-line', `Сайтов: ${profile.limits.sites_used} из ${profile.limits.sites_max}`),
            el('p', 'summary-line', `Повторов на каждый сайт: до ${profile.limits.regenerations_max}`),
        ];

        if (profile.subscription) {
            const sub = profile.subscription;
            const text = sub.is_in_grace
                ? `Подписка закончилась ${formatDate(sub.ends_at)}, уровень ещё действует в льготный период`
                : `Подписка действует до ${formatDate(sub.ends_at)}`;
            lines.push(el('p', 'summary-line', text));
        }

        const options = profile.billing?.payments_enabled ? profile.billing.options : [];

        if (options.length) {
            const buy = el('div', 'summary-buy');
            options.forEach((option) => {
                const label = option.is_upgrade ? 'Улучшить до' : 'Купить';
                buy.append(makeButton(`${label} «${option.label}» · ${option.price} ⭐ в месяц`, 'btn-primary', () => buyTier(option)));
            });
            lines.push(buy);
        }

        profileSummary.replaceChildren(head, ...lines);
    };

    const renderViews = (views) => {
        const box = el('div', 'views');
        box.append(el('span', 'views-total', `Просмотры: ${views.total}`));

        if (views.daily) {
            const max = Math.max(1, ...views.daily.map((day) => day.views));
            const chart = el('div', 'views-chart');
            chart.setAttribute('role', 'img');
            chart.setAttribute('aria-label', 'Просмотры за последние 14 дней');
            views.daily.forEach((day) => {
                const bar = el('span', 'views-bar');
                bar.style.height = Math.max(4, Math.round((day.views / max) * 100)) + '%';
                bar.title = `${day.date}: ${day.views}`;
                chart.append(bar);
            });
            box.append(chart, el('span', 'views-caption', 'за 14 дней'));
        }

        return box;
    };

    const openUrl = (url) => (tg.openLink ? tg.openLink(url) : window.open(url, '_blank'));

    const makeButton = (label, className, onClick) => {
        const button = el('button', 'btn ' + className, label);
        button.type = 'button';
        button.addEventListener('click', onClick);
        return button;
    };

    const TIER_RANK = { basic: 0, standard: 1, premium: 2 };
    let isPaying = false;

    // После оплаты подписку выдаёт вебхук, он может прийти не сразу: опрашиваем профиль до появления уровня
    const waitForTier = async (tier) => {
        for (let attempt = 0; attempt < 15; attempt++) {
            await loadProfile();
            if (currentTier !== null && TIER_RANK[currentTier] >= TIER_RANK[tier]) return true;
            await new Promise((resolve) => setTimeout(resolve, 2000));
        }
        return false;
    };

    // Покупка уровня: счёт с сервера, оплата в Telegram, затем обновление профиля
    const buyTier = async (option) => {
        if (isPaying) return;
        isPaying = true;

        try {
            const response = await fetch('/api/billing/invoice', {
                method: 'POST',
                headers: { ...authHeaders, 'Content-Type': 'application/json' },
                body: JSON.stringify({ tier: option.tier }),
            });
            const result = await response.json().catch(() => ({}));

            if (response.status === 429) throw new Error('Слишком много запросов. Попробуйте через минуту.');
            if (!response.ok) throw new Error(result?.message || 'Не удалось создать счёт');

            tg.openInvoice(result.invoice_url, async (status) => {
                try {
                    if (status === 'paid' || status === 'pending') {
                        const applied = await waitForTier(option.tier);
                        tg.showAlert(applied
                            ? `Оплата прошла. Уровень «${option.label}» подключён.`
                            : 'Оплата прошла, уровень подключится в течение минуты. Обновите профиль чуть позже.');
                    } else if (status === 'failed') {
                        tg.showAlert('Оплата не прошла. Попробуйте ещё раз.');
                    }
                } finally {
                    isPaying = false;
                }
            });
        } catch (error) {
            isPaying = false;
            tg.showAlert('Ошибка: ' + error.message);
        }
    };

    // Повтор и улучшение: запрос, затем перерисовка из свежего профиля
    const runAction = async (project, action) => {
        const response = await fetch(`/api/projects/${project.id}/${action}`, { method: 'POST', headers: authHeaders });
        const result = await response.json().catch(() => ({}));

        if (response.status === 429) throw new Error('Слишком много запросов. Попробуйте через минуту.');
        if (!response.ok) throw new Error(result?.message || 'Ошибка сервера');

        await loadProfile();
    };

    const confirmAction = (project, action, question) => {
        tg.showConfirm(question, async (agreed) => {
            if (!agreed) return;
            try {
                await runAction(project, action);
            } catch (error) {
                tg.showAlert('Ошибка: ' + error.message);
                loadProfile();
            }
        });
    };

    const renderCard = (project) => {
        const card = el('article', 'site-card');
        const top = el('div', 'site-top');
        top.append(el('h3', 'site-name', project.name), el('span', 'status status-' + project.status_color, project.status_label));
        card.append(top, el('p', 'site-meta', `Вид сайта: ${project.visible_tier_label}`));

        if (project.status === 'completed') card.append(renderViews(project.views));

        if (project.url) {
            const link = el('a', 'site-link', project.url);
            link.href = project.url;
            link.addEventListener('click', (event) => {
                event.preventDefault();
                openUrl(project.url);
            });
            card.append(link);
        }

        const actions = el('div', 'site-actions');
        const can = project.actions;

        if (can.can_open) actions.append(makeButton('Открыть', 'btn-primary', () => openUrl(project.url)));
        if (can.can_retry) {
            actions.append(makeButton('Повторить', 'btn-primary', () => confirmAction(project, 'regenerate', 'Повторить генерацию сайта?')));
        }
        if (can.can_regenerate) {
            actions.append(makeButton(
                `Перегенерировать (осталось ${project.regenerations.left})`,
                'btn-secondary',
                () => confirmAction(project, 'regenerate', `Перегенерировать сайт? Это займёт один из повторов, останется ${project.regenerations.left - 1}.`),
            ));
        }
        if (can.can_upgrade) {
            actions.append(makeButton(`Улучшить до «${can.upgrade_to_label}»`, 'btn-secondary', () => confirmAction(
                project,
                'upgrade',
                `Улучшить сайт до уровня «${can.upgrade_to_label}»? Он будет создан заново по тем же данным и займёт один повтор.`,
            )));
        }

        if (actions.children.length) card.append(actions);
        if (can.upgrade_hint) card.append(el('p', 'site-hint', can.upgrade_hint));
        if (project.status === 'pending' || project.status === 'generating') {
            card.append(el('p', 'site-hint', 'Сайт появится здесь и придёт в чат, когда будет готов.'));
        }

        return card;
    };

    const renderProfile = (profile) => {
        renderSummary(profile);
        currentTier = profile.tier;
        hasGenerating = profile.has_generating;

        if (!profile.projects.length) {
            siteList.replaceChildren(el('p', 'empty', 'Пока нет ни одного сайта. Создайте первый на вкладке «Создать сайт».'));
            return;
        }

        siteList.replaceChildren(...profile.projects.map(renderCard));
    };

    function stopPolling() {
        clearTimeout(pollTimer);
        pollTimer = null;
    }

    // Опрос идёт только пока открыта вкладка профиля, окно видно и есть сайты в генерации
    function schedulePoll() {
        stopPolling();
        if (activeTab !== 'profile' || document.hidden || !hasGenerating) return;
        pollTimer = setTimeout(() => loadProfile(), POLL_INTERVAL_MS);
    }

    async function loadProfile() {
        stopPolling();
        try {
            const response = await fetch('/api/profile', { headers: authHeaders });
            if (!response.ok) throw new Error('bad status');
            renderProfile(await response.json());
            profileLoaded = true;
        } catch (error) {
            if (!profileLoaded) {
                siteList.replaceChildren(el('p', 'empty', 'Не удалось загрузить профиль. Откройте вкладку ещё раз.'));
            }
        }
        schedulePoll();
    }

    const switchTab = (name) => {
        activeTab = name;
        const isProfile = name === 'profile';

        tabs.querySelectorAll('.tab').forEach((tab) => {
            const active = tab.dataset.tab === name;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', String(active));
        });
        createView.hidden = isProfile;
        profileView.hidden = !isProfile;

        if (isProfile) {
            mainButton.hide();
            loadProfile();
        } else {
            stopPolling();
            mainButton.show();
        }
    };

    tabs.querySelectorAll('.tab').forEach((tab) => tab.addEventListener('click', () => switchTab(tab.dataset.tab)));
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopPolling();
        } else if (activeTab === 'profile') {
            loadProfile();
        }
    });

    tabs.hidden = false;

    // Бот может открыть Mini App сразу на профиле: ?tab=profile
    if (new URLSearchParams(window.location.search).get('tab') === 'profile') switchTab('profile');

    mainButton.onClick(handleSubmit);
});
