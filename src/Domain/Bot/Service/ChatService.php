<?php

declare(strict_types=1);

namespace App\Domain\Bot\Service;

use App\Domain\Bot\Bot;
use App\Domain\Conversation\ConversationRepository;
use App\Domain\Bot\ValueObject\Message;

class ChatService
{
    private GptInterface $gpt;
    private ConversationRepository $conversationRepository;
    private ChatPromptService $chatPromptService;

    const RECENT_CONVERSATIONS_COUNT_FOR_GPT = 10;

    public function __construct(
        GptInterface $gpt,
        ConversationRepository $conversationRepository,
        ChatPromptService $chatPromptService
    ) {
        $this->gpt = $gpt;
        $this->conversationRepository = $conversationRepository;
        $this->chatPromptService = $chatPromptService;
    }

    public function generateAnswer(Bot $bot, Message $message): string
    {
        $recentConversations = $this->conversationRepository->findByBotId(
            $bot->getId(),
            self::RECENT_CONVERSATIONS_COUNT_FOR_GPT
        );

        $configRequests = $bot->getConfigRequests(usePersonal: true, useDefault: true);

        return $this->gpt->getAnswer(
            context: $this->chatPromptService->generateContext(
                $bot,
                $recentConversations,
                $configRequests
            ),
            message: $message->getContent(),
            useGoogleSearch: true,
        );
    }
}
