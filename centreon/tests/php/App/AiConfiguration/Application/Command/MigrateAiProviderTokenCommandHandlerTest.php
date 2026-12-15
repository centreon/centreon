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

use App\AiConfiguration\Application\Command\MigrateAiProviderTokenCommand;
use App\AiConfiguration\Application\Command\MigrateAiProviderTokenCommandHandler;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\AiProviderActivationConflictException;
use App\AiConfiguration\Domain\Exception\StoredApiTokenInvalidException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use PHPUnit\Framework\TestCase;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderTokenStorage;
use Tests\App\Shared\Double\FakeVault;

final class MigrateAiProviderTokenCommandHandlerTest extends TestCase
{
    private const VAULT_REFERENCE = 'secret::vault::configuration/aiProviders/abc-123::_AI_API_TOKEN';

    private FakeVault $vault;

    private FakeAiProviderRepository $repository;

    private FakeAiProviderTokenStorage $tokenStorage;

    private MigrateAiProviderTokenCommandHandler $handler;

    protected function setUp(): void
    {
        $this->vault = new FakeVault();
        $this->repository = new FakeAiProviderRepository();
        $this->tokenStorage = new FakeAiProviderTokenStorage();
        $this->handler = new MigrateAiProviderTokenCommandHandler($this->vault, $this->repository, $this->tokenStorage);
    }

    public function testAPlaintextTokenMovesToAnEntryOfItsOwn(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));

        $moved = ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));

        self::assertSame(1, $moved);
        self::assertSame([$aiProvider->id()->value], $this->repository->lockedIds);
        self::assertSame(['plain-token'], $this->tokenStorage->persistedTokens);
        self::assertSame(
            FakeAiProviderTokenStorage::STORED_PREFIX . 'plain-token',
            $this->repository->getById($aiProvider->id())->apiToken()?->value,
        );
        self::assertSame([], $this->tokenStorage->discardedTokens);
    }

    public function testTheRestOfTheConfigurationIsKept(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));

        ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));

        $saved = $this->repository->getById($aiProvider->id());
        self::assertSame('Anthropic production', $saved->name()->value);
        self::assertSame('https://api.anthropic.com', $saved->endpointUrl()->value);
        self::assertTrue($saved->isActivated());
    }

    public function testATokenAlreadyInTheVaultIsLeftAsItIs(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken(self::VAULT_REFERENCE));

        self::assertSame(0, ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id())));

        self::assertSame([], $this->tokenStorage->persistedTokens);
        self::assertSame(self::VAULT_REFERENCE, $this->repository->getById($aiProvider->id())->apiToken()?->value);
    }

    public function testAProviderWithoutATokenIsLeftAsItIs(): void
    {
        $aiProvider = $this->givenAiProvider(null, AiProviderTypeEnum::OpenAiCompatible);

        self::assertSame(0, ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id())));

        self::assertSame([], $this->tokenStorage->persistedTokens);
        self::assertNull($this->repository->getById($aiProvider->id())->apiToken());
    }

    public function testAProviderWhoseStoredEndpointIsNoLongerAcceptedStillMoves(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'), endpointUrl: 'https://llm.example.org');

        $moved = ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));

        self::assertSame(1, $moved);
        $saved = $this->repository->getById($aiProvider->id());
        self::assertSame(FakeAiProviderTokenStorage::STORED_PREFIX . 'plain-token', $saved->apiToken()?->value);
        self::assertSame('https://llm.example.org', $saved->endpointUrl()->value);
    }

    public function testAStoredValueThatIsNoValidTokenFailsTheProviderWithoutTouchingTheVault(): void
    {
        $aiProvider = $this->givenAiProvider($this->invalidStoredToken());

        try {
            ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
            self::fail('A stored value that is no token must fail the move of this provider.');
        } catch (StoredApiTokenInvalidException $exception) {
            self::assertSame('The API token stored in the database for this AI provider is not valid: set a new API token on that provider, or delete it, then run the command again.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }

        self::assertSame([], $this->tokenStorage->persistedTokens);
    }

    public function testASecondRunMovesNothing(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));

        ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
        $moved = ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));

        self::assertSame(0, $moved);
        self::assertSame(['plain-token'], $this->tokenStorage->persistedTokens);
    }

    public function testAFailedSaveDiscardsTheWrittenEntryAndFails(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));
        $this->repository->writeFailure = AiProviderActivationConflictException::anotherProviderEnabled();

        try {
            ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
            self::fail('A failed save must fail the move.');
        } catch (AiProviderActivationConflictException) {
        }

        // the fake repository shares the aggregate, so only the discard shows that nothing was saved
        self::assertSame([FakeAiProviderTokenStorage::STORED_PREFIX . 'plain-token'], $this->tokenStorage->discardedTokens);
    }

    public function testAVaultWriteFailureSavesNothing(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));
        $this->tokenStorage->persistThrows = true;

        try {
            ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
            self::fail('A failed vault write must fail the move.');
        } catch (VaultWriteFailedException $exception) {
            // a message the console can print: it names the provider by id, never the token
            self::assertStringNotContainsString('plain-token', $exception->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }

        self::assertSame([], $this->tokenStorage->discardedTokens);
        self::assertSame('plain-token', $this->repository->getById($aiProvider->id())->apiToken()?->value);
    }

    public function testAStorageThatHandsThePlainTokenBackSavesNothing(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));
        $this->tokenStorage->persistsPlainToken = true;

        try {
            ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
            self::fail('A token that did not reach the vault must fail the move.');
        } catch (VaultWriteFailedException $exception) {
            self::assertInstanceOf(\LogicException::class, $exception->getPrevious());
        }

        self::assertSame('plain-token', $this->repository->getById($aiProvider->id())->apiToken()?->value);
    }

    public function testItRefusesToRunWithoutAVault(): void
    {
        $aiProvider = $this->givenAiProvider(new StoredApiToken('plain-token'));
        $this->vault->vaultEnabled = false;

        try {
            ($this->handler)(new MigrateAiProviderTokenCommand($aiProvider->id()));
            self::fail('Without a vault there is nowhere to move the token to.');
        } catch (VaultNotConfiguredException) {
        }

        self::assertSame([], $this->tokenStorage->persistedTokens);
    }

    /**
     * A value ApiToken refuses but StoredApiToken accepts would reach the handler's guard: none exists today
     * (a row is rebuilt through StoredApiToken), the guard covers ApiToken gaining a rule. Built without the
     * constructor to stand for it.
     */
    private function invalidStoredToken(): StoredApiToken
    {
        $apiToken = (new \ReflectionClass(StoredApiToken::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(StoredApiToken::class, 'value'))->setValue($apiToken, '');

        return $apiToken;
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
