<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\GeminiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GeminiServicePrivacyTest extends TestCase
{
    public function test_api_key_is_redacted_from_connection_failure_messages(): void
    {
        config([
            'gemini.api_key' => 'private-test-api-key',
            'gemini.model' => 'configured-test-model',
        ]);

        Http::fake(function ($request) {
            throw new ConnectionException('Request failed: '.$request->url());
        });

        try {
            (new GeminiService)->generateContent([], [], 'Test prompt');
            $this->fail('The fake connection should fail.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('private-test-api-key', $exception->getMessage());
            $this->assertStringContainsString('[REDACTED]', $exception->getMessage());
        }
    }
}
