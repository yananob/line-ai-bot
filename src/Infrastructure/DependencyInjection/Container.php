<?php

declare(strict_types=1);

namespace App\Infrastructure\DependencyInjection;

use App\Application\ChatApplicationService;
use App\Application\TriggerApplicationService;
use App\Application\CommandHandler\CommandHandlerDispatcher;
use App\Application\CommandHandler\CommandHandlerFactory;
use App\Domain\Bot\Bot;
use App\Domain\Bot\Service\ChatPromptService;
use App\Domain\Bot\Service\ChatService;
use App\Domain\Bot\Service\WebSearchDomainService;
use App\Domain\Bot\Service\CommandAndTriggerService;
use App\Infrastructure\Gemini\GeminiApiClient;
use App\Infrastructure\Gpt\GeminiGptClient;
use App\Infrastructure\Logger\Logger;
use App\Infrastructure\Gcp\CloudFunctionUtils;
use App\Infrastructure\Http\BotConfigController;
use App\Infrastructure\Http\LineWebhookController;
use App\Infrastructure\Line\LineClient;
use App\Infrastructure\Persistence\Firestore\FirestoreBotRepository;
use App\Infrastructure\Persistence\Firestore\FirestoreConversationRepository;
use App\Infrastructure\Search\GeminiWebSearchTool;

class Container
{
    private ?FirestoreBotRepository $botRepository = null;
    private ?FirestoreConversationRepository $conversationRepository = null;
    private ?ChatPromptService $chatPromptService = null;
    private ?ChatService $chatService = null;
    private ?WebSearchDomainService $webSearchDomainService = null;
    private ?GeminiApiClient $geminiApiClient = null;
    private ?GeminiGptClient $gptClient = null;
    private ?CommandAndTriggerService $commandAndTriggerService = null;
    private ?GeminiWebSearchTool $webSearchTool = null;
    private ?LineClient $lineClient = null;
    private ?Logger $logger = null;

    public function __construct()
    {
    }

    public function getBotRepository(): FirestoreBotRepository
    {
        if ($this->botRepository === null) {
            $this->botRepository = new FirestoreBotRepository();
        }
        return $this->botRepository;
    }

    public function getConversationRepository(): FirestoreConversationRepository
    {
        if ($this->conversationRepository === null) {
            $this->conversationRepository = new FirestoreConversationRepository();
        }
        return $this->conversationRepository;
    }

    public function getChatPromptService(): ChatPromptService
    {
        if ($this->chatPromptService === null) {
            $this->chatPromptService = new ChatPromptService();
        }
        return $this->chatPromptService;
    }

    public function getChatService(): ChatService
    {
        if ($this->chatService === null) {
            $this->chatService = new ChatService(
                $this->getGptClient(),
                $this->getConversationRepository(),
                $this->getChatPromptService(),
                $this->getWebSearchDomainService()
            );
        }
        return $this->chatService;
    }

    public function getWebSearchDomainService(): WebSearchDomainService
    {
        if ($this->webSearchDomainService === null) {
            $this->webSearchDomainService = new WebSearchDomainService(
                $this->getGptClient(),
                $this->getWebSearchTool(),
                function (string $message): void {
                    $this->getLogger()->log($message);
                }
            );
        }
        return $this->webSearchDomainService;
    }

    private function getGeminiApiKey(): string
    {
        $apiKey = getenv('GEMINI_API_KEY_LINE_AI_BOT');
        if ($apiKey === false || trim($apiKey) === '') {
            throw new \RuntimeException('GEMINI_API_KEY_LINE_AI_BOT environment variable is not set.');
        }

        return $apiKey;
    }

    private function getGeminiApiClient(): GeminiApiClient
    {
        if ($this->geminiApiClient === null) {
            $this->geminiApiClient = new GeminiApiClient(
                $this->getGeminiApiKey(),
                'gemini-3.5-flash-lite',
                $this->getLogger()
            );
        }

        return $this->geminiApiClient;
    }

    public function getGptClient(): GeminiGptClient
    {
        if ($this->gptClient === null) {
            $this->gptClient = new GeminiGptClient($this->getGeminiApiClient());
        }
        return $this->gptClient;
    }

    public function getCommandAndTriggerService(): CommandAndTriggerService
    {
        if ($this->commandAndTriggerService === null) {
            $this->commandAndTriggerService = new CommandAndTriggerService($this->getGptClient());
        }
        return $this->commandAndTriggerService;
    }

    public function getWebSearchTool(): GeminiWebSearchTool
    {
        if ($this->webSearchTool === null) {
            $this->webSearchTool = new GeminiWebSearchTool($this->getGeminiApiClient());
        }
        return $this->webSearchTool;
    }

    public function getLineClient(): LineClient
    {
        if ($this->lineClient === null) {
            $rawConfig = getenv("LINE_TOKENS_N_TARGETS");
            $lineConfig = is_string($rawConfig) ? json_decode($rawConfig, true) : null;
            $tokens = (is_array($lineConfig) && isset($lineConfig["tokens"]) && is_array($lineConfig["tokens"]))
                ? $lineConfig["tokens"]
                : [];
            $presetTargetIds = (is_array($lineConfig) && isset($lineConfig["target_ids"]) && is_array($lineConfig["target_ids"]))
                ? $lineConfig["target_ids"]
                : [];

            $this->lineClient = new LineClient($tokens, $presetTargetIds);
        }
        return $this->lineClient;
    }

    public function getLogger(): Logger
    {
        if ($this->logger === null) {
            $this->logger = new Logger(CloudFunctionUtils::getFunctionName());
        }
        return $this->logger;
    }

    public function createConfigApplicationService(): \App\Application\Config\ConfigApplicationService
    {
        // Use /tmp for GCF compatibility as the filesystem is read-only.
        $cachePath = sys_get_temp_dir() . '/bladeone_cache';
        return new \App\Application\Config\ConfigApplicationService(
            $this->getBotRepository(),
            $this->getConversationRepository(),
            __DIR__ . '/../../../views',
            $cachePath
        );
    }

    public function createTriggerApplicationService(): TriggerApplicationService
    {
        return new TriggerApplicationService(
            $this->getBotRepository(),
            $this->getLineClient(),
            $this,
            $this->getLogger()
        );
    }

    public function createChatApplicationService(Bot $bot): ChatApplicationService
    {
        $messageHandlers = CommandHandlerFactory::createMessageHandlers(
            $this->getCommandAndTriggerService(),
            $this->getBotRepository(),
            $this->getChatService(),
            $this->getConversationRepository()
        );
        $postbackHandlers = CommandHandlerFactory::createPostbackHandlers($this->getBotRepository());
        $dispatcher = new CommandHandlerDispatcher($messageHandlers, $postbackHandlers);

        return new ChatApplicationService(
            $bot,
            $this->getCommandAndTriggerService(),
            $dispatcher,
            $this->getLogger()
        );
    }

    public function createBotConfigController(): BotConfigController
    {
        return new BotConfigController($this->createConfigApplicationService());
    }

    public function createLineWebhookController(): LineWebhookController
    {
        return new LineWebhookController(
            $this->getBotRepository(),
            $this->getLineClient(),
            $this->getLogger(),
            $this
        );
    }
}
