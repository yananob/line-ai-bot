<?php

declare(strict_types=1);

namespace App\Domain\Bot\Service;

use App\Domain\Bot\Messages;
use Throwable;

class WebSearchDomainService
{
    private GptInterface $gpt;
    private ?WebSearchInterface $webSearchTool;
    /** @var callable(string): void */
    private $logger;

    public function __construct(GptInterface $gpt, ?WebSearchInterface $webSearchTool = null, ?callable $logger = null)
    {
        $this->gpt = $gpt;
        $this->webSearchTool = $webSearchTool;
        $this->logger = $logger ?? static function (string $message): void {
        };
    }

    public function performWebSearchIfNeeded(string $messageContent): ?string
    {
        if (!$this->shouldPerformWebSearch($messageContent)) {
            ($this->logger)('Web search decision: not needed');
            return null;
        }
        ($this->logger)('Web search decision: needed');

        if (!($this->webSearchTool instanceof WebSearchInterface)) {
            ($this->logger)('Web search skipped: tool is not configured. Falling back to normal answer.');
            return Messages::MESSAGE_WEB_SEARCH_FAILED;
        }

        try {
            $result = $this->webSearchTool->search($messageContent, 5);
        } catch (Throwable $e) {
            ($this->logger)('Web search failed: ' . get_class($e) . ': ' . $e->getMessage() . ' Falling back to normal answer.');
            return Messages::MESSAGE_WEB_SEARCH_FAILED;
        }

        if (str_starts_with($result, 'Error:')) {
            ($this->logger)('Web search returned error: ' . $result . ' Falling back to normal answer.');
            return Messages::MESSAGE_WEB_SEARCH_FAILED;
        }

        return $result;
    }

    /**
     * Decisionモデルの出力（{"needs_search": bool}）を機械的に解釈する。
     * 判定失敗・想定外の形式の場合は検索しない。
     */
    private function shouldPerformWebSearch(string $messageContent): bool
    {
        try {
            $response = $this->gpt->getAnswer(
                context: Messages::PROMPT_JUDGE_WEB_SEARCH,
                message: $messageContent,
                options: ['responseMimeType' => 'application/json'],
            );
        } catch (Throwable $e) {
            ($this->logger)('Web search decision failed: ' . get_class($e) . ': ' . $e->getMessage());
            return false;
        }

        $decoded = json_decode(trim($response), true);
        if (!is_array($decoded) || !array_key_exists('needs_search', $decoded) || !is_bool($decoded['needs_search'])) {
            ($this->logger)('Web search decision has unexpected format: ' . mb_substr($response, 0, 200));
            return false;
        }

        return $decoded['needs_search'];
    }
}
