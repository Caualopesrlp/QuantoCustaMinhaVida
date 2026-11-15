<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatAiController extends Controller
{
    public function __construct(
        private readonly AiAgentService $aiAgentService,
    ) {}

    public function history(Request $request): JsonResponse
    {
        $messages = $this->aiAgentService->getRecentHistory($request->user());

        return response()->json([
            'messages' => $messages,
        ]);
    }

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $result = $this->aiAgentService->processUserMessage($request->user(), $validated['message']);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $this->aiAgentService->clearHistory($request->user());

        return response()->json([
            'success' => true,
        ]);
    }

    public function undo(Request $request, int $messageId): JsonResponse
    {
        $success = $this->aiAgentService->undoMessageAction($request->user(), $messageId);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Ação desfeita com sucesso.' : 'Não foi possível desfazer esta ação.',
        ]);
    }
}
