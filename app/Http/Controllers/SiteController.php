<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class SiteController extends Controller
{

    public function __construct(
        private readonly ProjectService $projectService,
    ) {}

    /**
     * @param string $slug
     * @return Factory|View
     */
    public function show(string $slug)
    {
        $project = $this->projectService->getProjectBySlug($slug);

        if (!$project || !$project->isCompleted()) {
            abort(404);
        }

        return view('site.show', compact('project'));
    }
}
