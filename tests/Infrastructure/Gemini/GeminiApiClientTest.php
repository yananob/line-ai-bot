<?php

declare(strict_types=1);

namespace Tests\Infrastructure\Gemini;

use App\Infrastructure\Gemini\GeminiApiClient;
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

    public function test_groundingMetadataがない場合も通常の回答を返す(): void
    {
        $sleeps = [];
        $client = $this->client([$this->ok()], $sleeps);

        $this->assertSame('ok', $client->generateText(['contents' => []]));
    }
}
