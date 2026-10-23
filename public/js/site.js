/* Поведение публичного сайта без библиотек: счётчики, карусель галереи, форма заявки. Без JS страница остаётся рабочей. */
(function () {
    'use strict';

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Счётчики: число плавно растёт при появлении в окне. Итоговое значение уже есть в HTML. */
    function initCounters() {
        var items = document.querySelectorAll('[data-count-to]');

        if (!items.length || reducedMotion || !('IntersectionObserver' in window)) return;

        var format = new Intl.NumberFormat('ru-RU');

        function run(el) {
            var target = parseInt(el.getAttribute('data-count-to'), 10);
            var start = null;
            var duration = 1400;

            function frame(now) {
                if (start === null) start = now;
                var progress = Math.min((now - start) / duration, 1);
                var eased = 1 - Math.pow(1 - progress, 3);
                el.textContent = format.format(Math.round(target * eased)).replace(/\s/g, ' ');
                if (progress < 1) requestAnimationFrame(frame);
            }

            requestAnimationFrame(frame);

            // Если вкладка в фоне и анимация не идёт, итоговое число всё равно появится
            setTimeout(function () {
                el.textContent = format.format(target).replace(/\s/g, ' ');
                start = -1;
            }, duration + 400);
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                observer.unobserve(entry.target);
                run(entry.target);
            });
        }, { threshold: 0.4 });

        items.forEach(function (el) {
            if (!parseInt(el.getAttribute('data-count-to'), 10)) return;
            el.textContent = '0';
            observer.observe(el);
        });
    }

    /* Карусель: scroll-snap делает прокрутку (свайп, колесо), скрипт добавляет стрелки, точки и клавиатуру. */
    function initCarousel(root) {
        var track = root.querySelector('[data-carousel-track]');
        var prev = root.querySelector('[data-carousel-prev]');
        var next = root.querySelector('[data-carousel-next]');
        var dotsBox = root.querySelector('[data-carousel-dots]');
        var slides = track ? Array.prototype.slice.call(track.children) : [];

        if (!track || slides.length < 2) return;

        var dots = slides.map(function (slide, index) {
            var dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'carousel-dot';
            dot.setAttribute('aria-label', 'Фото ' + (index + 1));
            dot.addEventListener('click', function () { goTo(index); });
            dotsBox.appendChild(dot);
            return dot;
        });

        function currentIndex() {
            var best = 0;
            var bestDistance = Infinity;
            slides.forEach(function (slide, index) {
                var distance = Math.abs(slide.offsetLeft - track.offsetLeft - track.scrollLeft);
                if (distance < bestDistance) {
                    bestDistance = distance;
                    best = index;
                }
            });
            return best;
        }

        function goTo(index) {
            var slide = slides[Math.max(0, Math.min(index, slides.length - 1))];
            track.scrollTo({ left: slide.offsetLeft - track.offsetLeft, behavior: reducedMotion ? 'auto' : 'smooth' });
        }

        function update() {
            var index = currentIndex();
            var atStart = track.scrollLeft <= 2;
            var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;

            prev.disabled = atStart;
            next.disabled = atEnd;
            dots.forEach(function (dot, i) {
                var active = atEnd ? i === slides.length - 1 : i === index;
                if (active) dot.setAttribute('aria-current', 'true');
                else dot.removeAttribute('aria-current');
            });
        }

        var ticking = false;
        track.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(function () {
                ticking = false;
                update();
            });
        }, { passive: true });

        prev.addEventListener('click', function () { goTo(currentIndex() - 1); });
        next.addEventListener('click', function () { goTo(currentIndex() + 1); });

        track.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                goTo(currentIndex() - 1);
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                goTo(currentIndex() + 1);
            } else if (event.key === 'Home') {
                event.preventDefault();
                goTo(0);
            } else if (event.key === 'End') {
                event.preventDefault();
                goTo(slides.length - 1);
            }
        });

        window.addEventListener('resize', update);

        prev.hidden = false;
        next.hidden = false;
        dotsBox.hidden = false;
        root.classList.add('is-ready');
        update();
    }

    /* Форма заявки: отправка без перезагрузки, состояния «отправка», «успех», «ошибка». */
    function initLeadForm(form) {
        var submit = form.querySelector('[data-lead-submit]');
        var label = form.querySelector('[data-lead-label]');
        var status = form.querySelector('[data-lead-status]');
        var idleText = label.textContent;
        var sending = false;

        function show(kind, text) {
            status.className = 'lead-status is-' + kind;
            status.textContent = text;
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (sending) return;

            var data = {
                name: form.elements.name.value.trim(),
                phone: form.elements.phone.value.trim(),
                message: form.elements.message.value.trim(),
                consent: form.elements.consent.checked,
                website: form.elements.website.value
            };

            if (!data.name || !data.phone) {
                show('error', 'Укажите имя и телефон');
                return;
            }

            if (!data.consent) {
                show('error', 'Подтвердите согласие на обработку персональных данных');
                return;
            }

            sending = true;
            submit.disabled = true;
            label.textContent = 'Отправляем...';
            show('pending', '');

            fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(data)
            }).then(function (response) {
                if (response.ok) {
                    form.reset();
                    show('success', 'Спасибо! Заявка отправлена, я скоро свяжусь с вами.');
                    return;
                }

                if (response.status === 422) {
                    return response.json().then(function (body) {
                        var errors = body && body.errors ? Object.keys(body.errors) : [];
                        show('error', errors.length ? body.errors[errors[0]][0] : 'Проверьте введённые данные');
                    });
                }

                if (response.status === 429) {
                    show('error', 'Слишком много заявок. Попробуйте позже или позвоните по телефону.');
                    return;
                }

                show('error', 'Не удалось отправить заявку. Позвоните по телефону.');
            }).catch(function () {
                show('error', 'Нет связи. Проверьте интернет и попробуйте ещё раз.');
            }).then(function () {
                sending = false;
                submit.disabled = false;
                label.textContent = idleText;
            });
        });
    }

    function init() {
        initCounters();
        document.querySelectorAll('[data-carousel]').forEach(initCarousel);
        document.querySelectorAll('[data-lead-form]').forEach(initLeadForm);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
