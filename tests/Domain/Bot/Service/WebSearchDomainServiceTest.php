<?php

declare(strict_types=1);

namespace Tests\Domain\Bot\Service;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Domain\Bot\Service\WebSearchDomainService;
use App\Domain\Bot\Service\GptInterface;
use App\Domain\Bot\Service\WebSearchInterface;
use App\Domain\Bot\Messages;

final class WebSearchDomainServiceTest extends TestCase
{
    private GptInterface&MockObject $gptMock;
    private WebSearchInterface&MockObject $webSearchMock;
    private WebSearchDomainService $webSearchDomainService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gptMock = $this->createMock(GptInterface::class);
        $this->webSearchMock = $this->createMock(WebSearchInterface::class);
        $this->webSearchDomainService = new WebSearchDomainService($this->gptMock, $this->webSearchMock);
    }

    public function test_検索が不要な場合は検索を呼ばずnullを返す(): void
    {
        $this->gptMock->expects($this->once())
            ->method('getAnswer')
            ->with(
                $this->equalTo(Messages::PROMPT_JUDGE_WEB_SEARCH),
                $this->equalTo("こんにちは")
            )
            ->willReturn('{"needs_search": false}');

        $this->webSearchMock->expects($this->never())->method('search');

        $this->assertNull($this->webSearchDomainService->performWebSearchIfNeeded("こんにちは"));
    }

    public function test_検索が必要な場合は元の質問文で検索し追加のGPT呼び出しをしない(): void
    {
        $this->gptMock->expects($this->once())
            ->method('getAnswer')
            ->willReturn('{"needs_search": true}');

        $this->webSearchMock->expects($this->once())
            ->method('search')
            ->with($this->equalTo("今日の東京の天気を教えて"), $this->equalTo(5))
            ->willReturn("晴れ、最高気温10度");

        $result = $this->webSearchDomainService->performWebSearchIfNeeded("今日の東京の天気を教えて");
        $this->assertSame("晴れ、最高気温10度", $result);
    }

    /**
     * @dataProvider unexpectedDecisionProvider
     */
    public function test_判定結果が想定外の形式の場合は検索しない(string $response): void
    {
        $this->gptMock->method('getAnswer')->willReturn($response);
        $this->webSearchMock->expects($this->never())->method('search');

        $this->assertNull($this->webSearchDomainService->performWebSearchIfNeeded("質問"));
    }

    public static function unexpectedDecisionProvider(): array
    {
        return [
            'はい' => ['はい'],
            '空' => [''],
            'キー無し' => ['{"foo": true}'],
            '文字列のbool' => ['{"needs_search": "true"}'],
        ];
    }

    public function test_判定で例外が発生した場合は検索しない(): void
    {
        $this->gptMock->method('getAnswer')->willThrowException(new \RuntimeException('429'));
        $this->webSearchMock->expects($this->never())->method('search');

        $this->assertNull($this->webSearchDomainService->performWebSearchIfNeeded("質問"));
    }

    public function test_検索が失敗した場合は検索済みと誤認させないメッセージを返す(): void
    {
        $this->gptMock->method('getAnswer')->willReturn('{"needs_search": true}');
        $this->webSearchMock->method('search')->willThrowException(new \RuntimeException('429'));

        $result = $this->webSearchDomainService->performWebSearchIfNeeded("最新ニュース");
        $this->assertSame(Messages::MESSAGE_WEB_SEARCH_FAILED, $result);
    }

    public function test_検索ツールが未設定の場合は失敗メッセージを返す(): void
    {
        $service = new WebSearchDomainService($this->gptMock, null);
        $this->gptMock->method('getAnswer')->willReturn('{"needs_search": true}');

        $this->assertSame(Messages::MESSAGE_WEB_SEARCH_FAILED, $service->performWebSearchIfNeeded("最新ニュース"));
    }
}
