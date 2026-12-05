<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Bot\Service\WebSearchInterface;
use App\Infrastructure\Gemini\GeminiApiClient;

class GeminiWebSearchTool implements WebSearchInterface
{
    private GeminiApiClient $client;

    public function __construct(GeminiApiClient $client)
    {
        $this->client = $client;
    }

    public function search(string $query, int $numResults = 3): string
    {
        if (empty($query)) {
            return 'Error: Search query is empty.';
        }
        if ($numResults <= 0) {
            return 'Error: Number of results must be positive.';
        }

        return $this->client->generateText([
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => "ウェブ検索を行い、関連する情報を最大{$numResults}件、簡潔にまとめてください。\n検索クエリ: {$query}"],
                    ],
                ],
            ],
            'tools' => [
                ['google_search' => (object)[]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 200 * $numResults,
            ],
        ]);
    }
}
