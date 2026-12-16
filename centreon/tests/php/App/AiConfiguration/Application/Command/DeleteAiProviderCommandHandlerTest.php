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

use App\AiConfiguration\Application\Command\DeleteAiProviderCommand;
use App\AiConfiguration\Application\Command\DeleteAiProviderCommandHandler;
use App\AiConfiguration\Domain\Event\AiProviderDeleted;
use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\Shared\Double\EventBusSpy;

final class DeleteAiProviderCommandHandlerTest extends TestCase
{
    private const VAULT_REFERENCE = 'secret::vault::configuration/aiProviders/abc-123::_AI_API_TOKEN';

    private FakeAiProviderRepository $repository;

    private EventBusSpy $eventBus;

    private MockClock $clock;

    private DeleteAiProviderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeAiProviderRepository();
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock('2026-03-15 12:00:00');
        $this->handler = new DeleteAiProviderCommandHandler($this->repository, $this->eventBus, $this->clock);
    }

    public function testDeleteAiProvider(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production');

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        self::assertNull($this->repository->findOneByName(new AiProviderName('Anthropic production')));
    }

    public function testTheProviderIsLockedWhileItIsDeleted(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production');

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        self::assertSame([$aiProvider->id()->value], $this->repository->lockedIds);
    }

    public function testDeleteUnknownProviderThrows(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production');
        $this->repository->delete($aiProvider);

        $this->expectException(AiProviderNotFoundException::class);

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));
    }

    public function testDeletingTheActivatedProviderLeavesNoneActivated(): void
    {
        $activated = $this->givenAiProvider('Anthropic production', isActivated: true);
        $this->givenAiProvider('Mistral fallback');

        ($this->handler)(new DeleteAiProviderCommand($activated->id(), deletedBy: 1));

        self::assertSame(1, $this->repository->countAll());
        self::assertNull($this->repository->findActivated());
    }

    public function testTheVaultEntryOfTheTokenIsPurgedAfterTheCommit(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', apiToken: new StoredApiToken(self::VAULT_REFERENCE));

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        $events = $this->eventBus->getDispatchedEvents(AiProviderVaultPurgeRequested::class);
        self::assertCount(1, $events);
        self::assertSame(self::VAULT_REFERENCE, $events[0]->token->value);
        self::assertSame($aiProvider->id()->value, $events[0]->aiProviderId->value);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
        self::assertNull($this->repository->findOneByName($aiProvider->name()));
    }

    public function testAPlaintextTokenHasNothingToPurge(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production');

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    public function testAProviderWithoutATokenHasNothingToPurge(): void
    {
        $aiProvider = $this->givenAiProvider('Local Ollama', type: AiProviderTypeEnum::OpenAiCompatible, apiToken: null);

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
        self::assertNull($this->repository->findOneByName($aiProvider->name()));
    }

    public function testDispatchDeletedEvent(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production');

        ($this->handler)(new DeleteAiProviderCommand($aiProvider->id(), deletedBy: 1));

        $events = $this->eventBus->getDispatchedEvents(AiProviderDeleted::class);
        self::assertCount(1, $events);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
    }

    private function givenAiProvider(
        string $name,
        bool $isActivated = false,
        AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic,
        ?StoredApiToken $apiToken = new StoredApiToken('initial-token'),
    ): AiProvider {
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName($name),
            type: $type,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: $apiToken,
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: $isActivated,
        );
        $this->repository->add($aiProvider);

        return $aiProvider;
    }
}
