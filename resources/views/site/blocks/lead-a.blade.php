{{-- Форма заявки (средний и сложный уровень): отправляется через fetch (site.js), заявка уходит владельцу в Telegram --}}
@use('App\Enums\SiteIcon')
<section class="lead" id="lead">
    <div class="container">
        <h2 class="section-title">Оставить заявку</h2>
        <p class="lead-intro">Напишите, что нужно, и я перезвоню в ближайшее время</p>

        <form class="lead-form" data-lead-form action="{{ route('site.lead', $project->slug) }}" method="post" novalidate>
            <div class="lead-row">
                <label class="lead-field">
                    <span>Ваше имя</span>
                    <input type="text" name="name" maxlength="100" autocomplete="name" required>
                </label>
                <label class="lead-field">
                    <span>Телефон</span>
                    <input type="tel" name="phone" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="+7 999 123-45-67" required>
                </label>
            </div>
            <label class="lead-field">
                <span>Сообщение (необязательно)</span>
                <textarea name="message" rows="3" maxlength="1000"></textarea>
            </label>

            <label class="lead-consent">
                <input type="checkbox" name="consent" value="1" required>
                <span>Согласен на обработку имени и телефона для ответа на заявку по <a href="{{ route('site.privacy', $project->slug) }}" target="_blank" rel="noopener">политике конфиденциальности</a></span>
            </label>

            {{-- Honeypot: поле скрыто от людей, боты его заполняют --}}
            <div class="lead-trap" aria-hidden="true">
                <label>Сайт<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <button type="submit" class="btn lead-submit" data-lead-submit>
                {!! SiteIcon::SEND->svg() !!}<span data-lead-label>Отправить заявку</span>
            </button>
            <p class="lead-status" data-lead-status role="status" aria-live="polite"></p>
        </form>
    </div>
</section>
