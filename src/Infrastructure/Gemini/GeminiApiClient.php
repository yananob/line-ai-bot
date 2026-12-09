<?php

declare(strict_types=1);

namespace App\Infrastructure\Gemini;

use App\Infrastructure\Logger\Logger;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

class GeminiApiClient
{
    private ClientInterface $httpClient;
    private string $apiKey;
    private string $model;
    private ?Logger $logger;
    /** @var callable(int): void */
    private $sleeper;
    private int $maxRetries;

    private const MAX_RETRY_WAIT_SECONDS = 30;

    public function __construct(
        string $apiKey,
        string $model,
        ?Logger $logger = null,
        ?ClientInterface $httpClient = null,
        int $maxRetries = 2,
        ?callable $sleeper = null
    ) {
        if (trim($apiKey) === '') {
            throw new RuntimeException('GEMINI_API_KEY_LINE_AI_BOT environment variable is not set.');
        }

        $this->apiKey = $apiKey;
        $this->model = $model;
        $this->logger = $logger;
        $this->httpClient = $httpClient ?? new Client();
        $this->maxRetries = max(0, $maxRetries);
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function generateText(array $payload): string
    {
        if ($this->logger !== null) {
            $this->logger->log(
                'Gemini Request Payload: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            );
        }

        $response = $this->requestWithRetry($payload);

        $responseData = json_decode($response->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
        $parts = $responseData['candidates'][0]['content']['parts'] ?? null;

        if (!is_array($parts)) {
            throw new RuntimeException('Gemini response did not contain text content.');
        }

        $texts = [];
        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $texts[] = $part['text'];
            }
        }

        if ($texts === []) {
            throw new RuntimeException('Gemini response did not contain text content.');
        }

        $answer = implode('', $texts);
        if ($this->logger !== null) {
            $this->logger->log('Gemini Response: ' . $answer);
        }

        return $answer;
    }

    /**
     * 429エラー時のみ、上限付きでバックオフしながらリトライする。
     * Retry-Afterヘッダがある場合はそれを尊重する。
     */
    private function requestWithRetry(array $payload): ResponseInterface
    {
        $attempt = 0;
        while (true) {
            try {
                return $this->httpClient->request(
                    'POST',
                    'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->model) . ':generateContent',
                    [
                        'query' => ['key' => $this->apiKey],
                        'json' => $payload,
                    ]
                );
            } catch (BadResponseException $e) {
                $response = $e->getResponse();
                $status = $response->getStatusCode();
                $this->logError($status, $response, $attempt);

                if ($status !== 429 || $attempt >= $this->maxRetries) {
                    throw $e;
                }

                $wait = $this->getRetryWaitSeconds($response, $attempt);
                $attempt++;
                $this->logger?->log("Gemini API retry #{$attempt} after {$wait}s (HTTP 429)");
                ($this->sleeper)($wait);
            }
        }
    }

    private function getRetryWaitSeconds(ResponseInterface $response, int $attempt): int
    {
        $retryAfter = trim($response->getHeaderLine('Retry-After'));
        if ($retryAfter !== '' && ctype_digit($retryAfter)) {
            return min((int)$retryAfter, self::MAX_RETRY_WAIT_SECONDS);
        }

        return min(2 ** ($attempt + 1), self::MAX_RETRY_WAIT_SECONDS);
    }

    private function logError(int $status, ResponseInterface $response, int $retryCount): void
    {
        if ($this->logger === null) {
            return;
        }

        $body = mb_substr((string)$response->getBody(), 0, 500);
        $this->logger->log("Gemini API error: status={$status}, retries={$retryCount}, body={$body}");
    }
}
