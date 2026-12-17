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

use App\AiConfiguration\Application\Command\RevertAiProviderTokenCommand;
use App\AiConfiguration\Application\Command\RevertAiProviderTokenCommandHandler;
use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\VaultEntryHoldsNoValidTokenException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultReferenceNamesNoValidEntryException;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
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
use Tests\App\Shared\Double\FakeVault;

final class RevertAiProviderTokenCommandHandlerTest extends TestCase
{
    private const VAULT_REFERENCE = 'secret::vault::configuration/aiProviders/3f1b7a52-8d0e-4c6a-9b1f-2a5d7e9c4b10::_AI_API_TOKEN';

    private FakeVault $vault;

    private FakeAiProviderRepository $repository;

    private EventBusSpy $eventBus;

    private MockClock $clock;

    private RevertAiProviderTokenCommandHandler $handler;

    protected function setUp(): void
    {
        $this->vault = new FakeVault();
        $this->vault->resolved[self::VAULT_REFERENCE] = 'the-plain-token';
        $this->repository = new FakeAiProviderRepository();
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock('2026-03-15 12:00:00');
        $this->handler = new RevertAiProviderTokenCommandHandler($this->vault, $this->repository, $this->eventBus, $this->clock);
    }

    public function testAVaultTokenComesBackAsPlaintextAndItsEntryIsPurgedAfterTheCommit(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));

        $moved = ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));

        self::assertSame(1, $moved);
        self::assertSame([$aiProvider->id()->value], $this->repository->lockedIds);
        $saved = $this->repository->getById($aiProvider->id())->apiToken();
        self::assertSame('the-plain-token', $saved?->value);
        self::assertFalse($saved->isVaultReference());
        $events = $this->eventBus->getDispatchedEvents(AiProviderVaultPurgeRequested::class);
        self::assertCount(1, $events);
        self::assertSame(self::VAULT_REFERENCE, $events[0]->token->value);
        self::assertSame($aiProvider->id()->value, $events[0]->aiProviderId->value);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
        // purged once committed, not synchronously
        self::assertSame([], $this->vault->deleteCalls);
    }

    public function testAPlaintextTokenIsLeftAsItIs(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));

        self::assertSame(0, ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id())));

        self::assertSame('plain-token', $this->repository->getById($aiProvider->id())->apiToken()?->value);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    public function testAProviderWithoutATokenIsLeftAsItIs(): void
    {
        $aiProvider = $this->givenAiProvider(null, AiProviderTypeEnum::OpenAiCompatible);

        self::assertSame(0, ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id())));

        self::assertNull($this->repository->getById($aiProvider->id())->apiToken());
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    public function testAnEntryThatCanNotBeReadLeavesTheProviderAsItIs(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));
        $this->vault->resolveThrows = true;

        try {
            ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));
            self::fail('An unreadable entry must fail the move of this provider.');
        } catch (ApiTokenUnavailableException) {
        }

        self::assertSame(self::VAULT_REFERENCE, $this->repository->getById($aiProvider->id())->apiToken()?->value);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    public function testAnEmptyValueInTheVaultFailsTheProviderAndKeepsItsReference(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));
        $this->vault->resolved[self::VAULT_REFERENCE] = '';

        $this->assertHoldsNoValidToken($aiProvider);
    }

    public function testAReferenceWhoseUuidIsMalformedFailsTheProvider(): void
    {
        $reference = 'secret::vault::configuration/aiProviders/..::_AI_API_TOKEN';
        $aiProvider = $this->givenAiProvider(new StoredApiToken($reference));
        // resolving would fail: the reference must be refused before it is resolved
        $this->vault->resolveThrows = true;

        try {
            ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));
            self::fail('A reference naming no valid entry must fail the move of this provider.');
        } catch (VaultReferenceNamesNoValidEntryException $exception) {
            self::assertSame('The vault reference stored for this AI provider names no valid entry: set a new API token on that provider, or delete it, then run the command again.', $exception->getMessage());
        }

        self::assertSame($reference, $this->repository->getById($aiProvider->id())->apiToken()?->value);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    public function testAReferenceInTheVaultFailsTheProviderAndKeepsItsReference(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));
        $this->vault->resolved[self::VAULT_REFERENCE] = 'secret::vault::configuration/aiProviders/other::_AI_API_TOKEN';

        $this->assertHoldsNoValidToken($aiProvider);
    }

    public function testAFailedSaveDoesNotPurgeTheEntry(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));
        $this->repository->writeFailure = AiProviderActivationConflictException::anotherProviderEnabled();

        try {
            ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));
            self::fail('A failed save must fail the move.');
        } catch (AiProviderActivationConflictException) {
        }

        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
        self::assertSame([], $this->vault->deleteCalls);
    }

    public function testItRefusesToRunWithoutAVault(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));
        $this->vault->vaultEnabled = false;

        try {
            ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));
            self::fail('Without a vault the token can not be read.');
        } catch (VaultNotConfiguredException) {
        }

        self::assertSame(self::VAULT_REFERENCE, $this->repository->getById($aiProvider->id())->apiToken()?->value);
    }

    public function testAProviderWhoseStoredEndpointIsNoLongerAcceptedStillComesBack(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE), endpointUrl: 'https://llm.example.org');

        $moved = ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));

        self::assertSame(1, $moved);
        $saved = $this->repository->getById($aiProvider->id());
        self::assertSame('the-plain-token', $saved->apiToken()?->value);
        self::assertSame('https://llm.example.org', $saved->endpointUrl()->value);
    }

    private function assertHoldsNoValidToken(AiProvider $aiProvider, string $reference = self::VAULT_REFERENCE): void
    {
        try {
            ($this->handler)(new RevertAiProviderTokenCommand($aiProvider->id()));
            self::fail('A vault entry without a valid token must fail the move of this provider.');
        } catch (VaultEntryHoldsNoValidTokenException $exception) {
            // constant: never the value found in the vault
            self::assertSame('The vault entry of this AI provider holds no valid API token: set a new API token on that provider, or delete it, then run the command again.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }

        self::assertSame($reference, $this->repository->getById($aiProvider->id())->apiToken()?->value);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderVaultPurgeRequested::class));
    }

    private function givenAiProvider(
        ?StoredApiToken $apiToken,
        AiProviderTypeEnum $type = AiProviderTypeEnum::Anthropic,
        string $endpointUrl = 'https://api.anthropic.com',
    ): AiProvider {
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: $apiToken,
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: true,
        );
        $this->repository->add($aiProvider);

        return $aiProvider;
    }
}
