<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpt;

use App\Domain\Bot\Service\GptInterface;
use App\Domain\Bot\Messages;
use App\Infrastructure\Gemini\GeminiApiClient;
use GuzzleHttp\Exception\BadResponseException;

class GeminiGptClient implements GptInterface
{
    private GeminiApiClient $client;

    public function __construct(GeminiApiClient $client)
    {
        $this->client = $client;
    }

    public function getAnswer(
        string $context,
        string $message,
        array $options = [],
        bool $useGoogleSearch = false
    ): string
    {
        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $context],
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $message],
                    ],
                ],
            ],
        ];

        if ($useGoogleSearch) {
            $payload['tools'] = [
                ['google_search' => (object)[]],
            ];
        }

        if ($options !== []) {
            $payload['generationConfig'] = $options;
        }

        try {
            return $this->client->generateText($payload);
        } catch (BadResponseException $e) {
            if ($useGoogleSearch && $e->getResponse()?->getStatusCode() === 429) {
                return Messages::MESSAGE_GOOGLE_SEARCH_FAILED;
            }

            throw $e;
        }
    }
}
