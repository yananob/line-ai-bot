<?php

declare(strict_types=1);

namespace App\Infrastructure\Gemini;

use App\Infrastructure\Logger\Logger;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;

class GeminiApiClient
{
    private ClientInterface $httpClient;
    private string $apiKey;
    private string $model;
    private ?Logger $logger;

    public function __construct(
        string $apiKey,
        string $model,
        ?Logger $logger = null,
        ?ClientInterface $httpClient = null
    ) {
        if (trim($apiKey) === '') {
            throw new RuntimeException('GEMINI_API_KEY_LINE_AI_BOT environment variable is not set.');
        }

        $this->apiKey = $apiKey;
        $this->model = $model;
        $this->logger = $logger;
        $this->httpClient = $httpClient ?? new Client();
    }

    public function generateText(array $payload): string
    {
        if ($this->logger !== null) {
            $this->logger->log(
                'Gemini Request Payload: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            );
        }

        $response = $this->httpClient->request(
            'POST',
            'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->model) . ':generateContent',
            [
                'query' => ['key' => $this->apiKey],
                'json' => $payload,
            ]
        );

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
}
