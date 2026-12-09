<?php

declare(strict_types=1);

namespace Tests\Infrastructure\Search;

use App\Infrastructure\Gemini\GeminiApiClient;
use App\Infrastructure\Search\GeminiWebSearchTool;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class GeminiWebSearchToolTest extends TestCase
{
    public function test_search_usesGeminiGoogleSearchTool(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent',
                $this->callback(function (array $options): bool {
                    $googleSearchTool = $options['json']['tools'][0]['google_search'] ?? null;

                    return is_object($googleSearchTool)
                        && $options['json']['generationConfig']['maxOutputTokens'] === 400
                        && str_contains($options['json']['contents'][0]['parts'][0]['text'], '質問: test query');
                })
            )
            ->willReturn(new Response(
                200,
                [],
                '{"candidates":[{"content":{"parts":[{"text":"Search results"}]}}]}'
            ));

        $client = new GeminiApiClient('test-key', 'gemini-3.5-flash-lite', null, $httpClient);
        $searchTool = new GeminiWebSearchTool($client);

        $this->assertSame('Search results', $searchTool->search('test query', 2));
    }

    public function test_search_rejectsInvalidArguments(): void
    {
        $client = new GeminiApiClient('test-key', 'gemini-3.5-flash-lite');
        $searchTool = new GeminiWebSearchTool($client);

        $this->assertSame('Error: Search query is empty.', $searchTool->search(''));
        $this->assertSame('Error: Number of results must be positive.', $searchTool->search('test', 0));
    }
}
