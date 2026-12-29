<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\GeminiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiServiceTest extends TestCase
{
    public function test_unsupported_configured_model_falls_back_to_a_supported_model(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.model' => 'retired-model',
        ]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/models/retired-model:generateContent')) {
                return Http::response(['error' => ['message' => 'Model not found']], 404);
            }

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]]]]]);
        });

        $response = app(GeminiService::class)->generateContent([
            ['role' => 'user', 'parts' => [['text' => 'Teste']]],
        ]);

        $this->assertSame('OK', $response['candidates'][0]['content']['parts'][0]['text']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains(
            $request->url(),
            '/models/gemini-3.8-flash:generateContent',
        ));
    }

    public function test_transient_server_error_falls_back_to_an_alternative_model(): void
    {
        config([
            'gemini.api_key' => 'test-key',
            'gemini.model' => 'gemini-3.8-flash',
        ]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/models/gemini-3.8-flash:generateContent')) {
                return Http::response(['error' => ['message' => 'Temporary server error']], 500);
            }

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]]]]]);
        });

        $response = app(GeminiService::class)->generateContent([
            ['role' => 'user', 'parts' => [['text' => 'Teste']]],
        ]);

        $this->assertSame('OK', $response['candidates'][0]['content']['parts'][0]['text']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains(
            $request->url(),
            '/models/gemini-3.5-flash-lite:generateContent',
        ));
    }
}
