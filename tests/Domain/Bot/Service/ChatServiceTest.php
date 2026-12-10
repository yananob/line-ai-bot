<?php

declare(strict_types=1);

namespace Tests\Domain\Bot\Service;

use App\Domain\Bot\Bot;
use App\Domain\Conversation\ConversationRepository;
use App\Domain\Bot\Service\ChatPromptService;
use App\Domain\Bot\Service\GptInterface;
use App\Domain\Bot\ValueObject\Message;
use App\Domain\Bot\Service\ChatService;
use PHPUnit\Framework\TestCase;

final class ChatServiceTest extends TestCase
{
    private $gptMock;
    private $convRepoMock;
    private $promptService;
    private ChatService $chatService;

    protected function setUp(): void
    {
        $this->gptMock = $this->createMock(GptInterface::class);
        $this->convRepoMock = $this->createMock(ConversationRepository::class);
        $this->promptService = new ChatPromptService();
        $this->chatService = new ChatService(
            $this->gptMock,
            $this->convRepoMock,
            $this->promptService
        );
    }

    public function test_generateAnswer_includesHistoryAndEnablesGoogleSearchInOneGptCall(): void
    {
        $bot = new Bot("test");
        $conversation = new \App\Domain\Conversation\Conversation("test", \App\Domain\Conversation\ValueObject\Speaker::HUMAN, "previous question");
        $this->convRepoMock->expects($this->once())
            ->method('findByBotId')
            ->with("test", ChatService::RECENT_CONVERSATIONS_COUNT_FOR_GPT)
            ->willReturn([$conversation]);

        $this->gptMock->expects($this->once())
            ->method('getAnswer')
            ->with(
                $this->callback(static fn (string $context): bool => str_contains($context, "previous question")),
                "hello",
                [],
                true
            )
            ->willReturn("world");

        $message = new Message("hello", false);
        $answer = $this->chatService->generateAnswer($bot, $message);
        $this->assertSame("world", $answer);
    }
}
