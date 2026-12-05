<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpt;

use App\Domain\Bot\Service\GptInterface;
use App\Infrastructure\Gemini\GeminiApiClient;

class GeminiGptClient implements GptInterface
{
    private GeminiApiClient $client;

    public function __construct(GeminiApiClient $client)
    {
        $this->client = $client;
    }

    public function getAnswer(string $context, string $message, array $options = []): string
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

        if ($options !== []) {
            $payload['generationConfig'] = $options;
        }

        return $this->client->generateText($payload);
    }
}
