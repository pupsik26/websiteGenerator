<?php

namespace App\Http\Controllers;

use App\Http\Requests\FeedbackRequest;
use App\Services\FeedbackService;
use Illuminate\Http\JsonResponse;

class FeedbackController extends Controller
{
    public function __construct(private readonly FeedbackService $feedback) {}

    /**
     * Отзыв о сервисе из Mini App
     */
    public function store(FeedbackRequest $request): JsonResponse
    {
        $this->feedback->submit($request->telegramUser(), $request->feedbackMessage());

        return response()->json(['success' => true]);
    }
}
