<?php

declare(strict_types=1);

namespace Tests\Infrastructure\Gemini;

use App\Infrastructure\Gemini\GeminiApiClient;
use App\Infrastructure\Logger\Logger;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;

final class GeminiApiClientTest extends TestCase
{
    private function tooMany(array $headers = []): ClientException
    {
        return new ClientException('429', new Request('POST', 'x'), new Response(429, $headers, 'quota'));
    }

    private function ok(): Response
    {
        return new Response(200, [], '{"candidates":[{"content":{"parts":[{"text":"ok"}]}}]}');
    }

    private function client(array $queue, array &$sleeps, int $maxRetries = 2): GeminiApiClient
    {
        $http = new Client(['handler' => HandlerStack::create(new MockHandler($queue))]);
        return new GeminiApiClient('k', 'm', null, $http, $maxRetries, function (int $s) use (&$sleeps): void {
            $sleeps[] = $s;
        });
    }

    public function test_429はRetryAfterを尊重してリトライする(): void
    {
        $sleeps = [];
        $client = $this->client([$this->tooMany(['Retry-After' => '3']), $this->tooMany(), $this->ok()], $sleeps);

        $this->assertSame('ok', $client->generateText(['contents' => []]));
        $this->assertSame([3, 4], $sleeps);
    }

    public function test_リトライ上限に達したら例外を投げる(): void
    {
        $sleeps = [];
        $client = $this->client([$this->tooMany(), $this->tooMany(), $this->tooMany()], $sleeps);

        $this->expectException(ClientException::class);
        try {
            $client->generateText(['contents' => []]);
        } finally {
            $this->assertCount(2, $sleeps);
        }
    }

    public function test_429以外はリトライしない(): void
    {
        $sleeps = [];
        $err = new ClientException('400', new Request('POST', 'x'), new Response(400));
        $client = $this->client([$err, $this->ok()], $sleeps);

        $this->expectException(ClientException::class);
        try {
            $client->generateText(['contents' => []]);
        } finally {
            $this->assertSame([], $sleeps);
        }
    }

    public function test_429エラー時に原因調査用の情報をログに出力する(): void
    {
        $loggedMessages = [];
        $logger = $this->createMock(Logger::class);
        $logger->expects($this->atLeastOnce())
            ->method('log')
            ->willReturnCallback(function (string $message) use (&$loggedMessages): void {
                $loggedMessages[] = $message;
            });
        $response = new Response(
            429,
            ['Retry-After' => '7', 'x-goog-request-id' => 'request-123'],
            '{"error":{"status":"RESOURCE_EXHAUSTED","message":"quota exceeded"}}'
        );
        $http = new Client(['handler' => HandlerStack::create(new MockHandler([
            new ClientException('429', new Request('POST', 'x'), $response),
        ]))]);
        $client = new GeminiApiClient('secret-test-api-key', 'gemini-test-model', $logger, $http, 0);
        $payload = ['tools' => [['google_search' => new \stdClass()]]];

        try {
            $client->generateText($payload);
            $this->fail('Expected a 429 response to throw.');
        } catch (ClientException) {
            $errorLogs = array_values(array_filter(
                $loggedMessages,
                static fn(string $message): bool => str_contains($message, 'Gemini API error:')
            ));

            $this->assertCount(1, $errorLogs);
            $this->assertStringContainsString('model=gemini-test-model', $errorLogs[0]);
            $this->assertStringContainsString('google_search=true', $errorLogs[0]);
            $this->assertStringContainsString('retry_after=7', $errorLogs[0]);
            $this->assertStringContainsString('request_id=request-123', $errorLogs[0]);
            $this->assertStringContainsString('RESOURCE_EXHAUSTED', $errorLogs[0]);
            $this->assertStringNotContainsString('secret-test-api-key', implode("\n", $loggedMessages));
        }
    }

    public function test_groundingMetadataがない場合も通常の回答を返す(): void
    {
        $sleeps = [];
        $client = $this->client([$this->ok()], $sleeps);

        $this->assertSame('ok', $client->generateText(['contents' => []]));
    }
}
