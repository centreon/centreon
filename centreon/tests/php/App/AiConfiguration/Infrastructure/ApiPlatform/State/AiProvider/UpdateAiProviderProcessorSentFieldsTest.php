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

namespace Tests\App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider;

use ApiPlatform\Metadata\Patch;
use App\AiConfiguration\Application\Command\UpdatableAiProviderFieldEnum;
use App\AiConfiguration\Application\Command\UpdateAiProviderCommand;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\ResourceAiProviderTransformer;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\UpdateAiProviderProcessor;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Aggregate\AggregateRoot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Tests\App\Shared\Double\CommandBusSpy;

/**
 * What the processor hands to the command bus, without the HTTP kernel: the fields the body sends.
 */
final class UpdateAiProviderProcessorSentFieldsTest extends TestCase
{
    private CommandBusSpy $commandBus;

    private AiProvider $aiProvider;

    private UpdateAiProviderProcessor $processor;

    protected function setUp(): void
    {
        $this->aiProvider = new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: AiProviderTypeEnum::Anthropic,
            // no longer the official endpoint, which a PATCH without endpoint must not check again
            endpointUrl: new EndpointUrl('https://llm.example.org'),
            apiToken: new StoredApiToken('stored-token'),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
        (new \ReflectionProperty(AggregateRoot::class, 'id'))->setValue($this->aiProvider, new AiProviderId(3));

        $this->commandBus = new CommandBusSpy();
        $this->commandBus->result = $this->aiProvider;

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken(
            new CredentialUser(new Credential(
                identifier: new CredentialIdentifier('operator'),
                userId: new UserId(1),
                active: true,
            )),
            'main',
        ));
        $container = new Container();
        $container->set('security.token_storage', $tokenStorage);

        $this->processor = new UpdateAiProviderProcessor(
            $this->commandBus,
            new ResourceAiProviderTransformer(),
            new Security($container),
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param list<UpdatableAiProviderFieldEnum> $expected
     */
    #[DataProvider('bodies')]
    public function testTheCommandCarriesTheFieldsTheBodySends(array $body, array $expected): void
    {
        $this->process($body);

        self::assertCount(1, $this->commandBus->executed);
        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame($expected, $command->sentFields);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<UpdatableAiProviderFieldEnum>}>
     */
    public static function bodies(): iterable
    {
        yield 'the name' => [['name' => 'x'], [UpdatableAiProviderFieldEnum::Name]];

        yield 'a camelCase key' => [['isActivated' => true], [UpdatableAiProviderFieldEnum::IsActivated]];
    }

    public function testAnEndpointTheBodyLeavesOutStaysTheStoredOneWithoutBeingCheckedAgain(): void
    {
        $this->process(['name' => 'x']);

        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame('https://llm.example.org', $command->endpointUrl->value);
    }

    public function testANewTokenOfATypeWithAConfiguredEndpointKeepsTheStoredEndpointToBeChecked(): void
    {
        $this->aiProvider = new AiProvider(
            id: new AiProviderId(3),
            name: new AiProviderName('Local server'),
            type: AiProviderTypeEnum::OpenAiCompatible,
            endpointUrl: new EndpointUrl('http://169.254.169.254'),
            apiToken: new StoredApiToken('stored-token'),
            defaultModel: new ModelName('llama3'),
            fastModel: null,
            description: null,
            isActivated: false,
        );

        $this->process(['api_token' => 'a-new-token'], apiToken: 'a-new-token');

        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame([], $command->sentFields);
        self::assertSame('http://169.254.169.254', $command->endpointUrl->value);
    }

    public function testAnUnchangedEndpointTheRulesNowRefuseIsSentBackToTheCommand(): void
    {
        $this->givenAProvider(AiProviderTypeEnum::Bedrock, 'https://llm.example.org');

        $this->process(['name' => 'x', 'endpoint_url' => 'https://llm.example.org'], endpointUrl: 'https://llm.example.org');

        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame('https://llm.example.org', $command->endpointUrl->value);
        self::assertSame([UpdatableAiProviderFieldEnum::Name, UpdatableAiProviderFieldEnum::EndpointUrl], $command->sentFields);
    }

    public function testAnUnchangedRefusedEndpointSentWithATrailingSlashIsSentBackToTheCommand(): void
    {
        $this->givenAProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://169.254.169.254');

        $this->process(['name' => 'x', 'endpoint_url' => 'http://169.254.169.254/'], endpointUrl: 'http://169.254.169.254/');

        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame('http://169.254.169.254', $command->endpointUrl->value);
    }

    public function testASentEndpointOfAFixedEndpointTypeBecomesTheOfficialOne(): void
    {
        $this->process(['endpoint_url' => 'https://elsewhere.example.org'], endpointUrl: 'https://elsewhere.example.org');

        $command = $this->commandBus->executed[0];
        self::assertInstanceOf(UpdateAiProviderCommand::class, $command);
        self::assertSame('https://api.anthropic.com', $command->endpointUrl->value);
        self::assertSame([UpdatableAiProviderFieldEnum::EndpointUrl], $command->sentFields);
    }

    public function testAChangedEndpointTheRulesRefuseIsRejectedBeforeTheCommand(): void
    {
        $this->givenAProvider(AiProviderTypeEnum::OpenAiCompatible, 'http://10.0.0.12:8000');

        try {
            $this->process(['endpoint_url' => 'http://169.254.169.254'], endpointUrl: 'http://169.254.169.254');
            self::fail('A new endpoint the type refuses must be rejected.');
        } catch (InvalidAiProviderConfigurationException) {
            self::assertSame([], $this->commandBus->executed);
        }
    }

    private function givenAProvider(AiProviderTypeEnum $type, string $endpointUrl): void
    {
        $this->aiProvider = new AiProvider(
            id: new AiProviderId(3),
            name: new AiProviderName('Stored'),
            type: $type,
            endpointUrl: new EndpointUrl($endpointUrl),
            apiToken: new StoredApiToken('stored-token'),
            defaultModel: new ModelName('a-model'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function process(array $body, ?string $apiToken = null, ?string $endpointUrl = null): void
    {
        $previous = (new ResourceAiProviderTransformer())->transform($this->aiProvider);
        $data = clone $previous;
        $data->apiToken = $apiToken;
        if ($endpointUrl !== null) {
            $data->endpointUrl = $endpointUrl;
        }

        $request = new Request(content: json_encode($body, \JSON_THROW_ON_ERROR));

        $this->processor->process(
            $data,
            new Patch(),
            ['id' => 3],
            ['previous_data' => $previous, 'request' => $request],
        );
    }
}
