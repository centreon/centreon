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

namespace Tests\App\AiConfiguration\Application\Command;

use App\AiConfiguration\Application\Command\CreateAiProviderCommand;
use App\AiConfiguration\Application\Command\CreateAiProviderCommandHandler;
use App\AiConfiguration\Domain\Event\AiProviderCreated;
use App\AiConfiguration\Domain\Event\AiProviderUpdated;
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\ReasoningModeEnum;
use App\Shared\Application\Command\NonTransactionalCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderTokenStorage;
use Tests\App\Shared\Double\EventBusSpy;

final class CreateAiProviderCommandHandlerTest extends TestCase
{
    private FakeAiProviderRepository $repository;

    private FakeAiProviderTokenStorage $tokenStorage;

    private EventBusSpy $eventBus;

    private MockClock $clock;

    private CreateAiProviderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeAiProviderRepository();
        $this->tokenStorage = new FakeAiProviderTokenStorage();
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock('2026-03-15 12:00:00');
        $this->handler = new CreateAiProviderCommandHandler($this->repository, $this->tokenStorage, $this->eventBus, $this->clock);
    }

    public function testCreateAiProvider(): void
    {
        ($this->handler)($this->createCommand('Anthropic production'));

        self::assertNotNull($this->repository->findOneByName(new AiProviderName('Anthropic production')));
    }

    public function testFirstCreatedProviderBecomesDefault(): void
    {
        $aiProvider = ($this->handler)($this->createCommand('Anthropic production', isActivated: false));

        self::assertTrue($aiProvider->isActivated());
    }

    public function testSecondProviderDoesNotBecomeDefault(): void
    {
        $first = ($this->handler)($this->createCommand('Anthropic production'));
        $second = ($this->handler)($this->createCommand('Mistral fallback', isActivated: false));

        self::assertFalse($second->isActivated());
        self::assertSame($first->id()->value, $this->repository->findActivated()?->id()->value);
    }

    public function testCreatingDefaultProviderMovesTheDefaultFlag(): void
    {
        $first = ($this->handler)($this->createCommand('Anthropic production'));
        $second = ($this->handler)($this->createCommand('Mistral fallback', isActivated: true));

        self::assertTrue($second->isActivated());
        self::assertFalse($this->repository->getById($first->id())->isActivated());
        self::assertSame($second->id()->value, $this->repository->findActivated()?->id()->value);
    }

    public function testTheActivatedProviderIsLockedBeforeAnyOtherRead(): void
    {
        ($this->handler)($this->createCommand('Anthropic production'));
        $this->repository->reads = [];

        // not activated, the lock is taken all the same: whether it gets enabled is only known after countAll()
        ($this->handler)($this->createCommand('Mistral fallback', isActivated: false));

        self::assertSame(['findActivatedForUpdate', 'findOneByName', 'countAll'], $this->repository->reads);
    }

    public function testTheDisabledProviderIsReportedAsUpdated(): void
    {
        $first = ($this->handler)($this->createCommand('Anthropic production'));
        ($this->handler)($this->createCommand('Mistral fallback', isActivated: true));

        $updated = $this->eventBus->getDispatchedEvents(AiProviderUpdated::class);
        self::assertCount(1, $updated);
        $disabled = $updated[0]->aggregate;
        \assert($disabled instanceof AiProvider);
        self::assertSame($first->id()->value, $disabled->id()->value);
        self::assertFalse($disabled->isActivated());
        self::assertEquals($this->clock->now(), $updated[0]->firedAt());
    }

    public function testNoUpdateIsReportedWhenNoProviderGetsDisabled(): void
    {
        ($this->handler)($this->createCommand('Anthropic production'));
        ($this->handler)($this->createCommand('Mistral fallback', isActivated: false));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderUpdated::class));
    }

    public function testCannotCreateProviderWithSameName(): void
    {
        ($this->handler)($this->createCommand('Anthropic production'));

        $this->expectException(AiProviderAlreadyExistsException::class);

        ($this->handler)($this->createCommand('Anthropic production'));
    }

    public function testTokenGoesThroughTokenStorage(): void
    {
        $aiProvider = ($this->handler)($this->createCommand('Anthropic production'));

        self::assertSame(['a-token'], $this->tokenStorage->persistedTokens);
        self::assertSame(FakeAiProviderTokenStorage::STORED_PREFIX . 'a-token', $aiProvider->apiToken()?->value);
    }

    public function testAServerThatNeedsNoTokenIsCreatedWithoutOne(): void
    {
        $aiProvider = ($this->handler)($this->createCommand(
            'Local Ollama',
            type: AiProviderTypeEnum::OpenAiCompatible,
            apiToken: null,
            endpointUrl: 'http://ollama.internal:11434',
        ));

        self::assertNull($aiProvider->apiToken());
        self::assertSame([], $this->tokenStorage->persistedTokens);
    }

    public function testAHostedProviderIsNotCreatedWithoutAToken(): void
    {
        try {
            ($this->handler)($this->createCommand('Anthropic production', apiToken: null));
            self::fail('A hosted provider needs a token.');
        } catch (InvalidAiProviderConfigurationException) {
        }

        self::assertSame(0, $this->repository->countAll());
        self::assertSame([], $this->tokenStorage->persistedTokens);
    }

    public function testVaultWriteFailureSavesNothing(): void
    {
        $this->tokenStorage->persistThrows = true;

        try {
            ($this->handler)($this->createCommand('Anthropic production'));
            self::fail('A failed vault write must abort the creation.');
        } catch (VaultWriteFailedException) {
        }

        self::assertSame(0, $this->repository->countAll());
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderCreated::class));
    }

    public function testAFailedSaveRemovesTheWrittenToken(): void
    {
        $this->repository->writeFailure = AiProviderActivationConflictException::anotherProviderEnabled();

        try {
            ($this->handler)($this->createCommand('Anthropic production'));
            self::fail('A failed save must abort the creation.');
        } catch (AiProviderActivationConflictException) {
        }

        self::assertSame([FakeAiProviderTokenStorage::STORED_PREFIX . 'a-token'], $this->tokenStorage->discardedTokens);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderCreated::class));
    }

    public function testDispatchCreatedEvent(): void
    {
        ($this->handler)($this->createCommand('Anthropic production'));

        $events = $this->eventBus->getDispatchedEvents(AiProviderCreated::class);
        self::assertCount(1, $events);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
    }

    public function testModelsReasonMinimallyUnlessSetOtherwise(): void
    {
        $aiProvider = ($this->handler)($this->createCommand('Anthropic production'));
        $other = ($this->handler)(new CreateAiProviderCommand(
            name: new AiProviderName('Mistral fallback'),
            type: AiProviderTypeEnum::Mistral,
            apiToken: new ApiToken('a-token'),
            endpointUrl: new EndpointUrl('https://api.mistral.ai'),
            defaultModel: new ModelName('mistral-large-latest'),
            fastModel: new ModelName('mistral-small-latest'),
            description: null,
            isActivated: false,
            creatorId: 1,
            defaultModelReasoning: ReasoningModeEnum::Default,
        ));

        self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->defaultModelReasoning());
        self::assertSame(ReasoningModeEnum::Minimal, $aiProvider->fastModelReasoning());
        self::assertSame(ReasoningModeEnum::Default, $other->defaultModelReasoning());
        self::assertSame(ReasoningModeEnum::Minimal, $other->fastModelReasoning());
    }

    public function testTheCommandRunsInTheBusTransaction(): void
    {
        // the activation switch relies on it: the repository opens no transaction itself
        self::assertFalse(new \ReflectionClass(CreateAiProviderCommand::class)->implementsInterface(NonTransactionalCommand::class));
    }

    private function createCommand(
        string $name,
        bool $isActivated = false,
        AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic,
        ?ApiToken $apiToken = new ApiToken('a-token'),
        string $endpointUrl = 'https://api.anthropic.com',
    ): CreateAiProviderCommand {
        return new CreateAiProviderCommand(
            name: new AiProviderName($name),
            type: $type,
            apiToken: $apiToken,
            endpointUrl: new EndpointUrl($endpointUrl),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: $isActivated,
            creatorId: 1,
        );
    }
}
