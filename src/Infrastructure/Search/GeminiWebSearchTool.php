<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Bot\Service\WebSearchInterface;
use App\Infrastructure\Gemini\GeminiApiClient;
use Carbon\Carbon;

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

        $today = Carbon::now('Asia/Tokyo')->format('Y年m月d日');

        return $this->client->generateText([
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => "現在の日付は{$today}です。「今日」「最新」などの表現はこの日付を基準に解釈してください。\nウェブ検索を行い、以下の質問に答えるための関連情報を最大{$numResults}件、簡潔にまとめてください。\n質問: {$query}"],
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
