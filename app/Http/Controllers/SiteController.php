<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SiteController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function show(Request $request, string $slug): Response
    {
        $project = Project::where('slug', $slug)->firstOrFail();

        if ($project->isCompleted()) {
            if ($request->isMethod('GET')) {
                $this->analytics->recordView($project, $request->userAgent());
            }

            // Индексируются только сайты сложного уровня; остальным запрет и в заголовке
            return response()
                ->view('site.show', compact('project'))
                ->header('X-Robots-Tag', $project->isIndexable() ? 'index,follow' : 'noindex,nofollow');
        }

        // Ссылку могли открыть раньше, чем закончилась генерация:
        // показываем страницу ожидания (или ошибку), а не голый 404
        return response()
            ->view('site.pending', compact('project'), $project->isFailed() ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Политика обработки персональных данных из формы заявки конкретного сайта
     */
    public function privacy(string $slug): Response
    {
        $project = Project::where('slug', $slug)->firstOrFail();

        abort_unless($project->isCompleted(), 404);

        return response()
            ->view('site.privacy', compact('project'))
            ->header('X-Robots-Tag', 'noindex');
    }
}
