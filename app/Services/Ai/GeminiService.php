<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiService
{
    private string $apiKey;

    private string $model;

    private string $baseUrl;

    // Modelos com suporte oficial a generateContent em ordem de prioridade de fallback
    private const CANDIDATE_MODELS = [
        'gemini-3.8-flash',
        'gemini-3.5-flash',
        'gemini-flash-latest',
        'gemini-2.5-flash',
    ];

    public function __construct()
    {
        $this->apiKey = (string) config('gemini.api_key', '');
        $this->model = (string) config('gemini.model', 'gemini-3.8-flash');
        $this->baseUrl = (string) config('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey);
    }

    /**
     * @param  array<int, array{role: string, parts: array<int, mixed>}>  $contents
     * @param  array<int, mixed>  $tools
     * @return array<string, mixed>
     */
    public function generateContent(array $contents, array $tools = [], ?string $systemInstruction = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('A chave GEMINI_API_KEY não está configurada no seu arquivo .env.');
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.2,
                'topK' => 40,
                'topP' => 0.95,
            ],
        ];

        if ($systemInstruction) {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ];
        }

        if (! empty($tools)) {
            $payload['tools'] = [
                ['functionDeclarations' => $tools],
            ];
        }

        // Tenta o modelo configurado e faz fallback automático se houver 503 (sobrecarga) ou 404
        $modelsToTry = array_unique(array_merge([$this->model], self::CANDIDATE_MODELS));
        $lastError = null;

        foreach ($modelsToTry as $candidateModel) {
            $url = sprintf('%s/models/%s:generateContent?key=%s', $this->baseUrl, $candidateModel, $this->apiKey);

            try {
                /** @var Response $response */
                $response = Http::withHeaders([
                    'Content-Type' => 'application/json',
                ])
                    ->connectTimeout(15)
                    ->timeout(45)
                    ->post($url, $payload);

                if ($response->successful()) {
                    return (array) $response->json();
                }

                $status = $response->status();
                $body = $response->json();
                $msg = $this->redactApiKey((string) ($body['error']['message'] ?? $response->body()));

                Log::warning("Gemini API retornou {$status} no modelo {$candidateModel}: {$msg}");

                // Se for sobrecarga temporária do Google (503) ou 404, tenta o próximo modelo da lista
                if ($status === 503 || $status === 404 || $status === 429) {
                    $lastError = $msg;

                    continue;
                }

                throw new RuntimeException("Erro da API Gemini ({$status}): {$msg}");
            } catch (ConnectionException $e) {
                Log::warning("Timeout na conexão com o modelo {$candidateModel}, tentando próximo modelo...");
                $lastError = $this->redactApiKey($e->getMessage());

                continue;
            }
        }

        throw new RuntimeException('Todos os modelos do Gemini falharam ou estão sobrecarregados: '.$lastError);
    }

    private function redactApiKey(string $message): string
    {
        if ($this->apiKey === '') {
            return $message;
        }

        return str_replace($this->apiKey, '[REDACTED]', $message);
    }
}
