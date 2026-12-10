<?php

declare(strict_types=1);

namespace Tests\Infrastructure\Gpt;

use App\Infrastructure\Gemini\GeminiApiClient;
use App\Infrastructure\Gpt\GeminiGptClient;
use App\Infrastructure\Logger\Logger;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class GeminiGptClientTest extends TestCase
{
    public function test_getAnswer_sendsGeminiPayload_andLogsRequest(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $logger = $this->createMock(Logger::class);
        $loggedMessages = [];

        $logger->expects($this->exactly(2))
            ->method('log')
            ->willReturnCallback(function (string $message) use (&$loggedMessages): void {
                $loggedMessages[] = $message;
            });

        $httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent',
                $this->callback(function (array $options): bool {
                    return $options['query'] === ['key' => 'test-key']
                        && $options['json'] === [
                            'systemInstruction' => ['parts' => [['text' => 'system context']]],
                            'contents' => [
                                ['role' => 'user', 'parts' => [['text' => 'user message']]],
                            ],
                            'tools' => [
                                ['google_search' => (object)[]],
                            ],
                            'generationConfig' => ['temperature' => 0.7],
                        ];
                })
            )
            ->willReturn(new Response(
                200,
                [],
                '{"candidates":[{"content":{"parts":[{"text":"AI response"}]},"groundingMetadata":{"webSearchQueries":["Gemini grounding"],"groundingChunks":[{"web":{"uri":"https://example.com/source","title":"Example source"}}]}}]}'
            ));

        $apiClient = new GeminiApiClient('test-key', 'gemini-3.5-flash-lite', $logger, $httpClient);
        $gptClient = new GeminiGptClient($apiClient);

        $this->assertSame(
            "AI response\n\n【検索語】Gemini grounding\n【出典】\n- Example source: https://example.com/source",
            $gptClient->getAnswer('system context', 'user message', ['temperature' => 0.7], true)
        );
        $this->assertStringContainsString('Gemini Request Payload:', $loggedMessages[0]);
        $this->assertStringContainsString('user message', $loggedMessages[0]);
        $this->assertStringNotContainsString('test-key', $loggedMessages[0]);
        $this->assertStringContainsString('Gemini Response: AI response', $loggedMessages[1]);
        $this->assertStringContainsString('https://example.com/source', $loggedMessages[1]);
    }
}
