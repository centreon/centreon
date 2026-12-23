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

use App\AiConfiguration\Application\Command\UpdatableAiProviderFieldEnum;
use App\AiConfiguration\Application\Command\UpdateAiProviderCommand;
use App\AiConfiguration\Application\Command\UpdateAiProviderCommandHandler;
use App\AiConfiguration\Domain\Event\AiProviderUpdated;
use App\AiConfiguration\Domain\Exception\AiProviderAlreadyExistsException;
use App\AiConfiguration\Domain\Exception\AiProviderCanNotBeUpdatedException;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderDescription;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Model\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Model\AiProvider\ModelName;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use App\Shared\Application\Command\NonTransactionalCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\Shared\Double\EventBusSpy;

final class UpdateAiProviderCommandHandlerTest extends TestCase
{
    private FakeAiProviderRepository $repository;

    private EventBusSpy $eventBus;

    private MockClock $clock;

    private UpdateAiProviderCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = new FakeAiProviderRepository();
        $this->eventBus = new EventBusSpy();
        $this->clock = new MockClock('2026-03-15 12:00:00');
        $this->handler = new UpdateAiProviderCommandHandler($this->repository, $this->eventBus, $this->clock);
    }

    public function testRenameAiProvider(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        ($this->handler)($this->updateCommand($aiProvider, name: 'Anthropic renamed'));

        self::assertNotNull($this->repository->findOneByName(new AiProviderName('Anthropic renamed')));
    }

    public function testUpdateUnknownProviderThrows(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);
        $command = $this->updateCommand($aiProvider);
        $this->repository->delete($aiProvider);

        $this->expectException(AiProviderNotFoundException::class);

        ($this->handler)($command);
    }

    public function testCannotRenameToAnExistingName(): void
    {
        $this->givenAiProvider('Anthropic production', isActivated: true);
        $aiProvider = $this->givenAiProvider('Mistral fallback');

        $this->expectException(AiProviderAlreadyExistsException::class);

        ($this->handler)($this->updateCommand($aiProvider, name: 'Anthropic production', apiToken: 'new-token'));
    }

    public function testKeepingOwnNameIsAllowed(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        $updated = ($this->handler)($this->updateCommand($aiProvider));

        self::assertSame('Anthropic production', $updated->name()->value);
    }

    public function testDisablingTheActivatedProviderLeavesNoneActivated(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        ($this->handler)($this->updateCommand($aiProvider, isActivated: false));

        self::assertFalse($this->repository->getById($aiProvider->id())->isActivated());
        self::assertNull($this->repository->findActivated());
    }

    public function testEnablingAProviderDisablesTheCurrentlyActivatedOne(): void
    {
        $first = $this->givenAiProvider('Anthropic production', isActivated: true);
        $second = $this->givenAiProvider('Mistral fallback');

        ($this->handler)($this->updateCommand($second, isActivated: true));

        self::assertTrue($this->repository->getById($second->id())->isActivated());
        self::assertFalse($this->repository->getById($first->id())->isActivated());
    }

    public function testTheDisabledProviderIsReportedAsUpdated(): void
    {
        $first = $this->givenAiProvider('Anthropic production', isActivated: true);
        $second = $this->givenAiProvider('Mistral fallback');

        ($this->handler)($this->updateCommand($second, isActivated: true));

        $events = $this->eventBus->getDispatchedEvents(AiProviderUpdated::class);
        $updatedStates = array_map(
            static function (AiProviderUpdated $event): array {
                $aiProvider = $event->aggregate;
                \assert($aiProvider instanceof AiProvider);

                return [$aiProvider->id()->value, $aiProvider->isActivated()];
            },
            $events,
        );
        self::assertSame([[$second->id()->value, true], [$first->id()->value, false]], $updatedStates);
        foreach ($events as $event) {
            self::assertEquals($this->clock->now(), $event->firedAt());
        }
    }

    public function testNullTokenKeepsCurrentToken(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        $updated = ($this->handler)($this->updateCommand($aiProvider, apiToken: null));

        self::assertSame('initial-token', $updated->apiToken()?->value);
    }

    public function testChangingTheEndpointRequiresTheTokenAgainForATypeThatNeedsOne(): void
    {
        $aiProvider = $this->givenAiProvider(
            'Bedrock production',
            isActivated: true,
            type: AiProviderTypeEnum::Bedrock,
            endpointUrl: 'https://bedrock-mantle.us-east-1.api.aws',
        );

        try {
            ($this->handler)($this->updateCommand($aiProvider, apiToken: null, endpointUrl: 'https://bedrock-mantle.eu-west-1.api.aws'));
            self::fail('The stored token must not be kept for another endpoint.');
        } catch (AiProviderCanNotBeUpdatedException) {
        }

        self::assertSame('https://bedrock-mantle.us-east-1.api.aws', $this->repository->getById($aiProvider->id())->endpointUrl()->value);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderUpdated::class));
    }

    public function testTheStoredTokenOfAServerThatMayNeedNoneIsRemovedOnRequest(): void
    {
        $aiProvider = $this->givenAiProvider('Local Ollama', isActivated: true);

        ($this->handler)($this->updateCommand(
            $aiProvider,
            apiToken: null,
            endpointUrl: 'http://ollama.internal:11434',
            removeApiToken: true,
        ));

        $updated = $this->repository->getById($aiProvider->id());
        self::assertSame('http://ollama.internal:11434', $updated->endpointUrl()->value);
        self::assertNull($updated->apiToken());
    }

    public function testTheTokenCanBeRemovedWithoutChangingTheEndpoint(): void
    {
        $aiProvider = $this->givenAiProvider('Local gateway');

        ($this->handler)($this->updateCommand($aiProvider, removeApiToken: true));

        self::assertNull($this->repository->getById($aiProvider->id())->apiToken());
    }

    public function testAProviderWithoutATokenCanBeMovedToAnotherEndpoint(): void
    {
        $aiProvider = $this->givenAiProvider('Local Ollama', apiToken: null);

        ($this->handler)($this->updateCommand($aiProvider, endpointUrl: 'http://ollama-b.internal:11434'));

        self::assertSame('http://ollama-b.internal:11434', $this->repository->getById($aiProvider->id())->endpointUrl()->value);
    }

    public function testAProviderWithoutATokenCanBeEdited(): void
    {
        $aiProvider = $this->givenAiProvider('Local Ollama', apiToken: null);

        ($this->handler)($this->updateCommand($aiProvider, name: 'Local Ollama, renamed'));

        $updated = $this->repository->getById($aiProvider->id());
        self::assertNull($updated->apiToken());
    }

    public function testAProviderWithoutATokenCanBeGivenOne(): void
    {
        $aiProvider = $this->givenAiProvider('Local Ollama', apiToken: null);

        ($this->handler)($this->updateCommand($aiProvider, apiToken: 'a-new-token'));

        self::assertNotNull($this->repository->getById($aiProvider->id())->apiToken());
    }

    public function testChangingTheEndpointWithANewTokenIsAllowed(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        $updated = ($this->handler)(
            $this->updateCommand($aiProvider, apiToken: 'new-token', endpointUrl: 'https://llm.example.com')
        );

        self::assertSame('https://llm.example.com', $updated->endpointUrl()->value);
    }

    public function testATrailingSlashDoesNotChangeTheEndpoint(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        $updated = ($this->handler)(
            $this->updateCommand($aiProvider, apiToken: null, endpointUrl: 'https://api.anthropic.com/')
        );

        self::assertSame('initial-token', $updated->apiToken()?->value);
    }

    public function testDispatchUpdatedEvent(): void
    {
        $aiProvider = $this->givenAiProvider('Anthropic production', isActivated: true);

        ($this->handler)($this->updateCommand($aiProvider));

        $events = $this->eventBus->getDispatchedEvents(AiProviderUpdated::class);
        self::assertCount(1, $events);
        self::assertEquals($this->clock->now(), $events[0]->firedAt());
    }

    public function testASnapshotThatSendsOnlyTheNameKeepsTheStoredValuesOfTheOtherFields(): void
    {
        $this->givenAiProvider('Anthropic production');
        $stored = $this->givenAiProvider('Mistral fallback', isActivated: true);
        // what a request read earlier saw: the provider disabled, with other settings
        $stale = new UpdateAiProviderCommand(
            id: $stored->id(),
            name: new AiProviderName('Mistral renamed'),
            endpointUrl: new EndpointUrl('https://stale.example.com'),
            apiToken: null,
            defaultModel: new ModelName('stale-model'),
            fastModel: new ModelName('stale-fast-model'),
            description: new AiProviderDescription('a stale description'),
            isActivated: false,
            updatedBy: 1,
            removeApiToken: false,
            sentFields: [UpdatableAiProviderFieldEnum::Name],
        );

        $updated = ($this->handler)($stale);

        self::assertSame('Mistral renamed', $updated->name()->value);
        self::assertTrue($updated->isActivated());
        self::assertSame('https://api.anthropic.com', $updated->endpointUrl()->value);
        self::assertSame('claude-sonnet-4-6', $updated->defaultModel()->value);
        self::assertNull($updated->fastModel());
        self::assertNull($updated->description());
    }

    public function testASnapshotThatSendsOnlyTheActivationKeepsTheStoredName(): void
    {
        $first = $this->givenAiProvider('Anthropic production', isActivated: true);
        $second = $this->givenAiProvider('Mistral fallback');

        $updated = ($this->handler)($this->updateCommand(
            $second,
            name: 'Stale name',
            isActivated: true,
            sentFields: [UpdatableAiProviderFieldEnum::IsActivated],
        ));

        self::assertSame('Mistral fallback', $updated->name()->value);
        self::assertTrue($updated->isActivated());
        self::assertFalse($first->isActivated());
    }

    public function testAStaleCommandThatOnlyRotatesTheTokenKeepsTheStoredNameAndActivation(): void
    {
        $stored = $this->givenAiProvider('Mistral fallback', isActivated: true);

        $updated = ($this->handler)($this->updateCommand(
            $stored,
            name: 'Stale name',
            apiToken: 'rotated-token',
            isActivated: false,
            sentFields: [],
        ));

        self::assertSame('Mistral fallback', $updated->name()->value);
        self::assertTrue($updated->isActivated());
        self::assertSame('rotated-token', $updated->apiToken()?->value);
    }

    public function testAStaleActivationOfADisabledProviderIsIgnoredWhenNotSent(): void
    {
        $this->givenAiProvider('Anthropic production', isActivated: true);
        $stored = $this->givenAiProvider('Mistral fallback');

        $updated = ($this->handler)($this->updateCommand(
            $stored,
            name: 'Mistral renamed',
            isActivated: true,
            sentFields: [UpdatableAiProviderFieldEnum::Name],
        ));

        self::assertFalse($updated->isActivated());
        self::assertCount(1, $this->eventBus->getDispatchedEvents(AiProviderUpdated::class));
    }

    #[DataProvider('typesWithAnEndpointToConfigure')]
    public function testEnablingAProviderWhoseStoredEndpointTheTypeNoLongerAcceptsIsRefusedAndKeepsTheEnabledOne(
        AiProviderTypeEnum $type,
        string $endpointUrl,
    ): void {
        $current = $this->givenAiProvider('Anthropic production', isActivated: true);
        $stored = $this->givenAiProvider('Local server', type: $type, endpointUrl: $endpointUrl);

        try {
            ($this->handler)($this->updateCommand(
                $stored,
                isActivated: true,
                sentFields: [UpdatableAiProviderFieldEnum::IsActivated],
            ));
            self::fail('A provider whose endpoint is refused must not be enabled.');
        } catch (InvalidAiProviderConfigurationException) {
            self::assertTrue($this->repository->getById($current->id())->isActivated());
            self::assertFalse($this->repository->getById($stored->id())->isActivated());
            self::assertTrue($this->eventBus->shouldNotHaveDispatched(AiProviderUpdated::class));
        }
    }

    #[DataProvider('typesWithAnEndpointToConfigure')]
    public function testANewTokenOnAStoredEndpointTheTypeNoLongerAcceptsIsRefused(AiProviderTypeEnum $type, string $endpointUrl): void
    {
        $stored = $this->givenAiProvider('Local server', type: $type, endpointUrl: $endpointUrl);

        try {
            ($this->handler)($this->updateCommand($stored, apiToken: 'new-token', sentFields: []));
            self::fail('A new token must not go to an endpoint the type does not accept.');
        } catch (InvalidAiProviderConfigurationException) {
            self::assertSame('initial-token', $this->repository->getById($stored->id())->apiToken()?->value);
        }
    }

    /**
     * @return iterable<string, array{AiProviderTypeEnum, string}>
     */
    public static function typesWithAnEndpointToConfigure(): iterable
    {
        yield 'OpenAI-compatible on the metadata service' => [AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254'];

        yield 'Bedrock outside Mantle' => [AiProviderTypeEnum::Bedrock, 'https://llm.example.org'];
    }

    #[DataProvider('changesWithoutEndpoint')]
    public function testAProviderWhoseStoredEndpointIsNoLongerAcceptedCanStillBeChangedWithoutAnEndpoint(
        string $name,
        bool $wasActivated,
        bool $isActivated,
        UpdatableAiProviderFieldEnum $field,
    ): void {
        // a curated type, whose official endpoint is not the stored one
        $aiProvider = $this->givenAiProvider(
            'Anthropic production',
            isActivated: $wasActivated,
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: 'https://llm.example.org',
        );

        $updated = ($this->handler)($this->updateCommand(
            $aiProvider,
            name: $name,
            isActivated: $isActivated,
            sentFields: [$field],
        ));

        self::assertSame($name, $updated->name()->value);
        self::assertSame($isActivated, $updated->isActivated());
        self::assertSame('https://llm.example.org', $updated->endpointUrl()->value);
        self::assertSame('initial-token', $updated->apiToken()?->value);
    }

    /**
     * @return iterable<string, array{string, bool, bool, UpdatableAiProviderFieldEnum}>
     */
    public static function changesWithoutEndpoint(): iterable
    {
        yield 'rename' => ['Renamed', true, true, UpdatableAiProviderFieldEnum::Name];

        yield 'disable' => ['Anthropic production', true, false, UpdatableAiProviderFieldEnum::IsActivated];

        yield 'enable' => ['Anthropic production', false, true, UpdatableAiProviderFieldEnum::IsActivated];
    }

    public function testTheOfficialEndpointResolvedForAStaleStoredOneKeepsTheStoredToken(): void
    {
        $aiProvider = $this->givenAiProvider(
            'Anthropic production',
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: 'https://llm.example.org',
        );

        // what the edit form sends: the processor resolves the endpoint of a curated type to the official one
        $updated = ($this->handler)($this->updateCommand(
            $aiProvider,
            name: 'Renamed',
            endpointUrl: 'https://api.anthropic.com',
            sentFields: [UpdatableAiProviderFieldEnum::Name, UpdatableAiProviderFieldEnum::EndpointUrl],
        ));

        self::assertSame('https://api.anthropic.com', $updated->endpointUrl()->value);
        self::assertSame('initial-token', $updated->apiToken()?->value);
    }

    public function testANewTokenOfACuratedTypeMovesAStaleStoredEndpointToTheOfficialOne(): void
    {
        $aiProvider = $this->givenAiProvider(
            'Anthropic production',
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: 'https://llm.example.org',
        );

        $updated = ($this->handler)($this->updateCommand($aiProvider, apiToken: 'new-token', sentFields: []));

        self::assertSame('https://api.anthropic.com', $updated->endpointUrl()->value);
        self::assertSame('new-token', $updated->apiToken()?->value);
    }

    public function testAnExplicitEndpointChangeIsStillCheckedAgainstTheType(): void
    {
        $aiProvider = $this->givenAiProvider(
            'Anthropic production',
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: 'https://llm.example.org',
        );

        $this->expectException(InvalidAiProviderConfigurationException::class);

        ($this->handler)($this->updateCommand(
            $aiProvider,
            apiToken: 'new-token',
            endpointUrl: 'https://other.example.org',
            sentFields: [UpdatableAiProviderFieldEnum::EndpointUrl],
        ));
    }

    public function testTheCommandRunsInTheBusTransaction(): void
    {
        // the activation switch relies on it: the repository opens no transaction itself
        self::assertFalse(new \ReflectionClass(UpdateAiProviderCommand::class)->implementsInterface(NonTransactionalCommand::class));
    }

    private function givenAiProvider(
        string $name,
        bool $isActivated = false,
        // a type accepting any endpoint, to exercise the token reuse rule
        AiProviderTypeEnum $type = AiProviderTypeEnum::OpenAiCompatible,
        string $endpointUrl = 'https://api.anthropic.com',
        ?StoredApiToken $apiToken = new StoredApiToken('initial-token'),
    ): AiProvider {
        $aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName($name),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: $apiToken,
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: $isActivated,
        );
        $this->repository->add($aiProvider);

        return $aiProvider;
    }

    /**
     * @param list<UpdatableAiProviderFieldEnum>|null $sentFields null: all of them
     */
    private function updateCommand(
        AiProvider $aiProvider,
        ?string $name = null,
        ?string $apiToken = null,
        ?bool $isActivated = null,
        ?string $endpointUrl = null,
        bool $removeApiToken = false,
        ?array $sentFields = null,
    ): UpdateAiProviderCommand {
        return new UpdateAiProviderCommand(
            id: $aiProvider->id(),
            name: new AiProviderName($name ?? $aiProvider->name()->value),
            endpointUrl: $endpointUrl !== null ? new EndpointUrl($endpointUrl) : $aiProvider->endpointUrl(),
            apiToken: $apiToken !== null ? new ApiToken($apiToken) : null,
            defaultModel: $aiProvider->defaultModel(),
            fastModel: $aiProvider->fastModel(),
            description: $aiProvider->description(),
            isActivated: $isActivated ?? $aiProvider->isActivated(),
            updatedBy: 1,
            removeApiToken: $removeApiToken,
            sentFields: $sentFields ?? UpdatableAiProviderFieldEnum::cases(),
        );
    }
}
