@php $colors = $project->theme->colors(); @endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    @unless($project->isFailed())
        {{-- Страница сама обновится, когда сайт будет готов --}}
        <meta http-equiv="refresh" content="10">
    @endunless
    <title>{{ $project->isFailed() ? 'Сайт не создан' : 'Сайт создаётся…' }}</title>
    <style>
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; text-align: center; padding: 24px;
            background: {{ $colors['bg'] }}; color: {{ $colors['text'] }};
        }
        .spinner {
            width: 48px; height: 48px; margin: 0 auto 24px; border-radius: 50%;
            border: 4px solid {{ $colors['accent'] }}33; border-top-color: {{ $colors['accent'] }};
            animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        p { opacity: .7; max-width: 420px; }
    </style>
</head>
<body>
<main>
    @if($project->isFailed())
        <h1>Не удалось создать сайт</h1>
        <p>Попробуйте ещё раз: откройте бота и нажмите /start.</p>
    @else
        <div class="spinner"></div>
        <h1>Сайт создаётся…</h1>
        <p>Нейросеть пишет тексты. Обычно это занимает около минуты — страница обновится сама.</p>
    @endif
</main>
</body>
</html>
