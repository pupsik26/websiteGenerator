<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteLeadRequest;
use App\Models\Project;
use App\Services\LeadService;
use Illuminate\Http\JsonResponse;

class SiteLeadController extends Controller
{
    public function __construct(private readonly LeadService $leads) {}

    /**
     * Заявка с публичного сайта. Форма есть только на готовых сайтах среднего и сложного видимого уровня,
     * для остальных ответ 404.
     */
    public function store(SiteLeadRequest $request, string $slug): JsonResponse
    {
        $project = Project::where('slug', $slug)->firstOrFail();

        abort_unless($this->leads->isAvailable($project), 404);

        // Боту отвечаем так же, как человеку, но ничего не отправляем
        if (! $request->isSpam()) {
            $this->leads->submit(
                $project,
                trim((string) $request->input('name')),
                trim((string) $request->input('phone')),
                trim((string) $request->input('message')) ?: null,
            );
        }

        return response()->json(['success' => true]);
    }
}
