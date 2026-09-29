<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class SiteController extends Controller
{
    /**
     * @param string $slug
     * @return Factory|View
     */
    public function show(string $slug): Factory|View
    {
        $project = Project::where('slug', $slug)->firstOrFail();

        if ($project->status !== ProjectStatus::COMPLETED) {
            abort(404, 'Сайт еще не готов или произошла ошибка генерации.');
        }

        return view('site.show', compact('project'));
    }
}
