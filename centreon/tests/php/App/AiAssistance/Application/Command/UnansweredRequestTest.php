<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace Tests\App\AiAssistance\Application\Command;

use App\AiAssistance\Application\Command\CorrelateAlertsCommand;
use App\AiAssistance\Application\Command\CorrelateAlertsCommandHandler;
use App\AiAssistance\Application\Command\CorrelatedResource;
use App\AiAssistance\Application\Command\ExplainGraphCommand;
use App\AiAssistance\Application\Command\ExplainGraphCommandHandler;
use App\AiAssistance\Application\Command\ExplainResourceCommand;
use App\AiAssistance\Application\Command\ExplainResourceCommandHandler;
use App\AiAssistance\Application\Command\GraphMetric;
use App\AiAssistance\Application\Command\IncidentEvent;
use App\AiAssistance\Application\Command\SummarizeIncidentCommand;
use App\AiAssistance\Application\Command\SummarizeIncidentCommandHandler;
use App\AiAssistance\Application\Command\TranslateResourceFilterCommand;
use App\AiAssistance\Application\Command\TranslateResourceFilterCommandHandler;
use App\AiConfiguration\Domain\Llm\Exception\LlmConfigurationException;
use App\AiConfiguration\Domain\Llm\Exception\LlmException;
use App\AiConfiguration\Domain\Llm\Exception\LlmRequestFailedException;
use App\AiConfiguration\Domain\Llm\LlmClientFactoryInterface;
use App\AiConfiguration\Domain\Llm\LlmResponse;
use App\AiConfiguration\Domain\Llm\LlmUsage;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\Billing;
use App\AiConfiguration\Domain\Model\AiProvider\Currency;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\Pricing;
use App\AiConfiguration\Domain\Model\AiProvider\SpendLimit;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\TierPricing;
use App\AiConfiguration\Domain\Usage\BudgetStatusChecker;
use App\AiConfiguration\Infrastructure\Llm\MeteredLlmClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderUsageRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeLlmClient;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeLlmClientFactory;

/**
 * A model that refuses or answers nothing is still billed: the handler returns
 * the failure in its result instead of throwing, so that the transaction of the
 * command bus commits the usage row recorded for the call.
 */
final class UnansweredRequestTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(LlmClientFactoryInterface): ?LlmException}>
     */
    public static function provideHandlers(): iterable
    {
        yield 'correlate alerts' => [static fn (LlmClientFactoryInterface $factory): ?LlmRequestFailedException => new CorrelateAlertsCommandHandler($factory)(
            new CorrelateAlertsCommand([
                new CorrelatedResource('Ping', 'service', 'CRITICAL'),
                new CorrelatedResource('Pong', 'service', 'CRITICAL'),
            ])
        )->failure()];

        yield 'explain graph' => [static fn (LlmClientFactoryInterface $factory): ?LlmRequestFailedException => new ExplainGraphCommandHandler($factory)(
            new ExplainGraphCommand('Ping', 'service', [new GraphMetric('rta', 'ms', 1.0, 2.0, 1.5, 1.0)])
        )->failure()];

        yield 'explain resource' => [static fn (LlmClientFactoryInterface $factory): ?LlmRequestFailedException => new ExplainResourceCommandHandler($factory)(
            new ExplainResourceCommand('Ping', 'service', 'CRITICAL')
        )->failure()];

        yield 'summarize incident' => [static fn (LlmClientFactoryInterface $factory): ?LlmRequestFailedException => new SummarizeIncidentCommandHandler($factory)(
            new SummarizeIncidentCommand('Ping', 'service', 'CRITICAL', [new IncidentEvent('2026-06-12T08:00:00+02:00', 'status_change', 'down')])
        )->failure()];

        yield 'translate resource filter' => [static fn (LlmClientFactoryInterface $factory): ?LlmException => new TranslateResourceFilterCommandHandler($factory)(
            new TranslateResourceFilterCommand('critical services')
        )->failure()];
    }

    /**
     * @param \Closure(LlmClientFactoryInterface): ?LlmException $invoke
     */
    #[DataProvider('provideHandlers')]
    public function testARefusalIsReturnedAfterItsUsageIsRecorded(\Closure $invoke): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $factory = $this->factory($usageRepository, new FakeLlmClient(
            new LlmResponse('', 'a-model', new LlmUsage(37, 5), refusal: 'I can not help with that.')
        ));

        $failure = $invoke($factory);

        self::assertSame('The AI provider refused to answer: I can not help with that.', $failure?->getMessage());
        self::assertCount(1, $usageRepository->added);
    }

    /**
     * @param \Closure(LlmClientFactoryInterface): ?LlmException $invoke
     */
    #[DataProvider('provideHandlers')]
    public function testAnEmptyAnswerIsReturnedAfterItsUsageIsRecorded(\Closure $invoke): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $factory = $this->factory($usageRepository, new FakeLlmClient(
            new LlmResponse('', 'a-model', new LlmUsage(37, 3))
        ));

        $failure = $invoke($factory);

        self::assertStringContainsString('empty answer', (string) $failure?->getMessage());
        self::assertCount(1, $usageRepository->added);
    }

    public function testAnAnswerHasNoFailure(): void
    {
        $factory = $this->factory(new FakeAiProviderUsageRepository(), new FakeLlmClient(
            new LlmResponse('{"intent":"filter","query":"status:critical"}', 'a-model', new LlmUsage(37, 3))
        ));

        $result = new TranslateResourceFilterCommandHandler($factory)(new TranslateResourceFilterCommand('critical'));

        self::assertNull($result->failure());
        self::assertSame('status:critical', $result->query);
    }

    public function testARefusalOnTheCorrectionCallFailsAndBothCallsAreRecorded(): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $factory = $this->factory($usageRepository, new FakeLlmClient(queue: [
            new LlmResponse('not json', 'a-model', new LlmUsage(37, 3)),
            new LlmResponse('', 'a-model', new LlmUsage(40, 5), refusal: 'declined'),
        ]));

        $result = new TranslateResourceFilterCommandHandler($factory)(new TranslateResourceFilterCommand('critical'));

        self::assertSame('The AI provider refused to answer: declined', $result->failure()?->getMessage());
        self::assertCount(2, $usageRepository->added);
    }

    public function testAnAnswerStillInvalidAfterTheCorrectionIsNoFailureAndBothCallsAreRecorded(): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $factory = $this->factory($usageRepository, new FakeLlmClient(queue: [
            new LlmResponse('not json', 'a-model', new LlmUsage(37, 3)),
            new LlmResponse('still not json', 'a-model', new LlmUsage(40, 5)),
        ]));

        $result = new TranslateResourceFilterCommandHandler($factory)(new TranslateResourceFilterCommand('critical'));

        self::assertNull($result->failure());
        self::assertNotNull($result->invalidOutputReason);
        self::assertCount(2, $usageRepository->added);
    }

    public function testAFailedCorrectionCallIsReturnedAfterTheFirstUsageIsRecorded(): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $timeout = LlmRequestFailedException::fromTimeout(30);
        $factory = $this->factory($usageRepository, new FakeLlmClient(queue: [
            new LlmResponse('not json', 'a-model', new LlmUsage(37, 3)),
            $timeout,
        ]));

        $result = new TranslateResourceFilterCommandHandler($factory)(new TranslateResourceFilterCommand('critical'));

        self::assertSame($timeout, $result->failure());
        self::assertNull($result->invalidOutputReason);
        self::assertCount(1, $usageRepository->added);
        self::assertSame(1, $factory->activatedProviderCalls);
    }

    public function testASpendLimitReachedByTheFirstCallIsReturnedAfterItsUsageIsRecorded(): void
    {
        $usageRepository = new FakeAiProviderUsageRepository();
        $factory = $this->factory(
            $usageRepository,
            new FakeLlmClient(new LlmResponse('not json', 'a-model', new LlmUsage(37, 3))),
            new Billing(new Currency('USD'), new Pricing(new TierPricing(3.0, 15.0)), new SpendLimit(daily: 0.0001)),
        );

        $result = new TranslateResourceFilterCommandHandler($factory)(new TranslateResourceFilterCommand('critical'));

        self::assertInstanceOf(LlmConfigurationException::class, $result->failure());
        self::assertNull($result->invalidOutputReason);
        self::assertCount(1, $usageRepository->added);
        self::assertSame(1, $factory->activatedProviderCalls);
    }

    private function factory(
        FakeAiProviderUsageRepository $usageRepository,
        FakeLlmClient $inner,
        Billing $billing = new Billing(null, null, null),
    ): FakeLlmClientFactory {
        $container = new Container();
        $container->set('security.token_storage', new TokenStorage());

        return new FakeLlmClientFactory(new MeteredLlmClient(
            $inner,
            new AiProvider(
                id: new AiProviderId(1),
                name: new AiProviderName('Metered provider'),
                type: AiProviderTypeEnum::Anthropic,
                endpointUrl: new EndpointUrl('https://api.anthropic.com'),
                apiToken: new StoredApiToken('a-token'),
                defaultModel: new ModelName('claude-sonnet-4-6'),
                fastModel: null,
                description: null,
                isActivated: true,
                billing: $billing,
            ),
            $usageRepository,
            new BudgetStatusChecker($usageRepository, new MockClock('2026-03-15 12:00:00')),
            new Security($container),
            new MockClock('2026-03-15 12:00:00'),
        ));
    }
}
