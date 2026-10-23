<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Политика конфиденциальности — {{ $project->displayName() }}</title>
    <meta name="robots" content="noindex,nofollow">
    @php $colors = $project->theme->colors(); @endphp
    <style>
        :root {
            --bg-color: {{ $colors['bg'] }};
            --text-color: {{ $colors['text'] }};
            --accent-color: {{ $colors['accent'] }};
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
</head>
<body>
{{-- Шаблон политики для формы заявки. Текст общий и требует проверки юристом перед запуском. --}}
<main class="privacy">
    <div class="container privacy-content">
        <p><a href="{{ $project->url }}">← Вернуться на сайт</a></p>

        <h1>Политика обработки персональных данных</h1>

        <p>Политика относится к форме «Оставить заявку» на сайте «{{ $project->displayName() }}» ({{ $project->url }}).</p>

        <h2>Кто обрабатывает данные</h2>
        <p>Оператор персональных данных — владелец сайта {{ $project->ownerName() ?: $project->displayName() }}, город {{ $project->raw_data['city'] ?? '—' }}. Связаться с оператором можно по телефону {{ $project->raw_data['phone'] ?? '—' }}.</p>
        <p>Сайт создан в сервисе {{ config('services.telegram.bot_name') }}. Сервис по поручению владельца передаёт заявку ему в Telegram.</p>

        <h2>Какие данные и зачем</h2>
        <p>Имя, телефон и текст сообщения, которые вы указали в форме. Они нужны только для того, чтобы владелец сайта связался с вами по заявке.</p>

        <h2>Как обрабатываются данные</h2>
        <p>Заявка пересылается владельцу сайта сообщением в Telegram. Сервис не хранит имя, телефон и текст заявки в своей базе данных и не передаёт их третьим лицам, кроме доставки владельцу через Telegram.</p>

        <h2>Ваши права</h2>
        <p>Вы можете отозвать согласие и потребовать удалить ваши данные, обратившись к владельцу сайта по телефону выше.</p>

        <h2>Согласие</h2>
        <p>Отмечая галочку в форме, вы даёте согласие на обработку указанных данных для ответа на вашу заявку в соответствии с Федеральным законом № 152-ФЗ «О персональных данных».</p>
    </div>
</main>
</body>
</html>
