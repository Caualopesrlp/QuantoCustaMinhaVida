<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiAgentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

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
        if (! $request->user()->ai_data_consent_at) {
            return response()->json([
                'message' => 'Autorize o envio dos dados descritos no aviso de privacidade para usar o assistente.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'message' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image_consent' => $request->hasFile('image')
                ? ['required', 'accepted']
                : ['sometimes', 'accepted'],
        ]);
        $validator->after(function ($validator) use ($request): void {
            if (! $request->hasFile('image') && trim((string) $request->input('message', '')) === '') {
                $validator->errors()->add('message', 'Escreva uma mensagem ou anexe uma imagem.');
            }
        });
        $validated = $validator->validate();

        $image = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $image = [
                'mime_type' => (string) $file->getMimeType(),
                'data' => base64_encode($file->getContent()),
            ];
        }

        $message = trim((string) ($validated['message'] ?? ''));
        if ($message === '' && $image !== null) {
            $message = 'Leia a imagem anexada e proponha os lançamentos que identificar para minha revisão.';
        }

        $result = $this->aiAgentService->processUserMessage($request->user(), $message, $image);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ]);
    }

    public function updateConsent(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'accepted' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'ai_data_consent_at' => (bool) $validated['accepted']
                ? ($user->ai_data_consent_at ?? now())
                : null,
        ])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'consented' => (bool) $user->ai_data_consent_at,
            ]);
        }

        return redirect()->route('profile.edit')->with('status', 'ai-consent-updated');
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

    public function confirm(Request $request, int $messageId): JsonResponse
    {
        $validated = $request->validate([
            'receipt_items' => ['sometimes', 'array', 'min:1', 'max:10'],
        ]);
        $result = $this->aiAgentService->confirmMessageAction(
            $request->user(),
            $messageId,
            isset($validated['receipt_items']) ? $validated['receipt_items'] : null,
        );

        if (! $result['message']) {
            abort(404);
        }

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['success'] ? 200 : 409);
    }

    public function cancel(Request $request, int $messageId): JsonResponse
    {
        $success = $this->aiAgentService->cancelMessageAction($request->user(), $messageId);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Ação cancelada.' : 'Esta ação já foi confirmada ou cancelada.',
        ], $success ? 200 : 409);
    }
}
