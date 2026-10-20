<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Response;

class SiteController extends Controller
{
    public function show(string $slug): Response
    {
        $project = Project::where('slug', $slug)->firstOrFail();

        if ($project->isCompleted()) {
            return response()->view('site.show', compact('project'));
        }

        // Ссылку могли открыть раньше, чем закончилась генерация:
        // показываем страницу ожидания (или ошибку), а не голый 404
        return response()
            ->view('site.pending', compact('project'), $project->isFailed() ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex');
    }
}
