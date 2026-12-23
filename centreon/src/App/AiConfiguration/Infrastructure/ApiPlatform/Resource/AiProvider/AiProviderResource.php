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

namespace App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Model\AiProvider\ReasoningModeEnum;
use App\AiConfiguration\Domain\Security\AiProviderActionEnum;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\CreateAiProviderProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\DeleteAiProviderProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\DiscoverModelsProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\FetchModelPricesProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\FindAiProviderProvider;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\ListAiProvidersProvider;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\TestAiProviderProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\TestConnectionProcessor;
use App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider\UpdateAiProviderProcessor;
use App\Shared\Domain\Logging\Attribute\Sensitive;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'AiProvider',
    operations: [
        new Post(
            uriTemplate: '/administration/ai-providers',
            processor: CreateAiProviderProcessor::class,
            input: CreateAiProviderInput::class,
            openapi: new Model\Operation(
                summary: 'Create an AI provider configuration',
                description: 'Create an AI provider configuration. The first configuration is automatically '
                    . 'enabled, and at most one provider is enabled at a time: creating an enabled provider '
                    . 'disables the currently enabled one. The endpoint URL is only used for OpenAI-compatible '
                    . 'and Amazon Bedrock providers, where it is required (for Bedrock, the Mantle endpoint of '
                    . 'an AWS region).',
                responses: [
                    409 => new Model\Response('An AI provider configuration with this name already exists, or another provider was enabled at the same time'),
                    403 => new Model\Response('You are not allowed to create AI provider configurations'),
                    422 => new Model\Response('The endpoint URL is missing or not accepted for this provider type, or the billing fields do not go together'),
                ],
            ),
            securityPostValidation: "is_granted('" . AiProviderActionEnum::Create->value . "', object)",
            securityPostValidationMessage: 'You are not allowed to create AI provider configurations',
        ),
        new GetCollection(
            uriTemplate: '/administration/ai-providers',
            provider: ListAiProvidersProvider::class,
            output: AiProviderCollectionOutput::class,
            openapi: new Model\Operation(
                summary: 'List the AI provider configurations',
                responses: [
                    403 => new Model\Response('You are not allowed to access AI provider configurations'),
                ],
                parameters: [
                    new Model\Parameter(
                        name: 'name',
                        in: 'query',
                        description: 'Filter by name, e.g. ?name[lk]=anthropic (partial match) or ?name[eq]=Anthropic production (exact match)',
                        required: false,
                        schema: ['type' => 'object'],
                    ),
                    new Model\Parameter(
                        name: 'type',
                        in: 'query',
                        description: 'Filter by provider type. Multiple values can be provided using type[]=anthropic&type[]=mistral',
                        required: false,
                        schema: [
                            'type' => 'array',
                            'items' => [
                                'type' => 'string',
                                'enum' => [
                                    AiProviderTypeEnum::Anthropic->value,
                                    AiProviderTypeEnum::OpenAi->value,
                                    AiProviderTypeEnum::Mistral->value,
                                    AiProviderTypeEnum::Google->value,
                                    AiProviderTypeEnum::Bedrock->value,
                                    AiProviderTypeEnum::OpenAiCompatible->value,
                                ],
                            ],
                        ],
                    ),
                    new Model\Parameter(
                        name: 'is_activated',
                        in: 'query',
                        description: 'Filter by enabled state',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'sort',
                        in: 'query',
                        description: 'Sort by field and direction, e.g. ?sort[name]=ASC',
                        required: false,
                        schema: ['type' => 'object'],
                    ),
                ],
            ),
            security: "is_granted('" . AiProviderActionEnum::Read->value . "')",
            securityMessage: 'You are not allowed to access AI provider configurations',
        ),
        new Post(
            uriTemplate: '/administration/ai-providers/discover-models',
            processor: DiscoverModelsProcessor::class,
            input: DiscoverModelsInput::class,
            output: DiscoverModelsOutput::class,
            status: 200,
            openapi: new Model\Operation(
                summary: 'List the models a provider exposes, before saving it',
                description: 'Query the provider for the models it exposes, using the configuration entered '
                    . 'in the form (type, endpoint and token), without saving it. The typed token is used; '
                    . 'when omitted while editing, the stored token of the given provider is used, provided '
                    . 'the type and endpoint match the stored ones. Same '
                    . 'trust level as the test-connection endpoint.',
                responses: [
                    403 => new Model\Response('You are not allowed to configure AI providers'),
                    422 => new Model\Response('The endpoint URL is missing or not accepted for this provider type, or the provider rejected the request'),
                    502 => new Model\Response('The stored API token could not be read from the vault'),
                ],
            ),
            security: "is_granted('" . AiProviderActionEnum::Update->value . "')",
            securityMessage: 'You are not allowed to configure AI providers',
        ),
        new Post(
            uriTemplate: '/administration/ai-providers/model-prices',
            processor: FetchModelPricesProcessor::class,
            input: ModelPricesInput::class,
            output: ModelPricesOutput::class,
            status: 200,
            openapi: new Model\Operation(
                summary: 'Look up published model prices to prefill the form',
                description: 'Fetch the per-1M-token prices of the given models from the LiteLLM community '
                    . 'price catalog (downloaded from github.com through the platform proxy). Prices are in '
                    . 'USD; a model that is not found returns null prices. This is a convenience to prefill '
                    . 'the form: the values stay editable.',
                responses: [
                    403 => new Model\Response('You are not allowed to configure AI providers'),
                    502 => new Model\Response('The price catalog could not be fetched'),
                ],
            ),
            security: "is_granted('" . AiProviderActionEnum::Update->value . "')",
            securityMessage: 'You are not allowed to configure AI providers',
        ),
        new Post(
            uriTemplate: '/administration/ai-providers/{id}/test',
            requirements: ['id' => '[1-9]\d*'],
            processor: TestAiProviderProcessor::class,
            input: TestAiProviderInput::class,
            output: TestAiProviderOutput::class,
            status: 200,
            openapi: new Model\Operation(
                summary: 'Test an AI provider configuration',
                description: 'Send a minimal completion request to the provider to verify the endpoint, '
                    . 'the API token and the model. The outcome of the test is reported in the response '
                    . 'body: a failing provider does not make the request itself fail.',
                responses: [
                    404 => new Model\Response('AI provider configuration not found'),
                    403 => new Model\Response('You are not allowed to test AI provider configurations'),
                    409 => new Model\Response('The spend limit of the provider is reached'),
                    502 => new Model\Response('The stored API token could not be read from the vault'),
                ],
            ),
            securityPostValidation: "is_granted('" . AiProviderActionEnum::Update->value . "', object)",
            securityPostValidationMessage: 'You are not allowed to test AI provider configurations',
        ),
        new Post(
            uriTemplate: '/administration/ai-providers/test-connection',
            processor: TestConnectionProcessor::class,
            input: TestConnectionInput::class,
            output: TestAiProviderOutput::class,
            status: 200,
            openapi: new Model\Operation(
                summary: 'Test an AI provider configuration before saving it',
                description: 'Send a minimal completion request to verify the configuration entered in the '
                    . 'form (endpoint, token and model), without saving it. The typed token is used; when '
                    . 'omitted while editing, the stored token of the given provider is used, provided the '
                    . 'type and endpoint match the stored ones. The outcome '
                    . 'is reported in the response body. The provider still bills this minimal request, '
                    . 'but it is not metered against the configured spend limit.',
                responses: [
                    403 => new Model\Response('You are not allowed to test AI provider configurations'),
                    422 => new Model\Response('The endpoint URL is missing or not accepted for this provider type'),
                    502 => new Model\Response('The stored API token could not be read from the vault'),
                ],
            ),
            security: "is_granted('" . AiProviderActionEnum::Update->value . "')",
            securityMessage: 'You are not allowed to test AI provider configurations',
        ),
        new Get(
            uriTemplate: '/administration/ai-providers/{id}',
            provider: FindAiProviderProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an AI provider configuration',
                responses: [
                    404 => new Model\Response('AI provider configuration not found'),
                    403 => new Model\Response('You are not allowed to access AI provider configurations'),
                ],
            ),
            securityPostValidation: "is_granted('" . AiProviderActionEnum::Read->value . "', object)",
            securityPostValidationMessage: 'You are not allowed to access AI provider configurations',
        ),
        new Patch(
            uriTemplate: '/administration/ai-providers/{id}',
            provider: FindAiProviderProvider::class,
            processor: UpdateAiProviderProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update an AI provider configuration',
                description: 'Update an AI provider configuration. The provider type can not be changed. '
                    . 'Omitting the api_token field keeps the current token, unless the endpoint URL '
                    . 'changes: the token must then be provided again, or, for an OpenAI-compatible server '
                    . 'that needs none, removed with remove_api_token. At most one provider is '
                    . 'enabled: enabling a provider disables the currently enabled one, and disabling '
                    . 'the enabled provider turns AI features off.',
                responses: [
                    404 => new Model\Response('AI provider configuration not found'),
                    403 => new Model\Response('You are not allowed to update AI provider configurations'),
                    409 => new Model\Response('An AI provider configuration with this name already exists, or another provider was enabled at the same time'),
                ],
            ),
            securityPostValidation: "is_granted('" . AiProviderActionEnum::Update->value . "', object)",
            securityPostValidationMessage: 'You are not allowed to update AI provider configurations',
        ),
        new Delete(
            uriTemplate: '/administration/ai-providers/{id}',
            provider: FindAiProviderProvider::class,
            processor: DeleteAiProviderProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an AI provider configuration',
                description: 'Delete an AI provider configuration. Deleting the enabled provider '
                    . 'turns AI features off.',
                responses: [
                    404 => new Model\Response('AI provider configuration not found'),
                    403 => new Model\Response('You are not allowed to delete AI provider configurations'),
                ],
            ),
            securityPostValidation: "is_granted('" . AiProviderActionEnum::Delete->value . "', object)",
            securityPostValidationMessage: 'You are not allowed to delete AI provider configurations',
        ),
    ],
)]
final class AiProviderResource
{
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public int $id,

        #[ApiProperty(
            description: 'Name of the AI provider configuration',
            openapiContext: ['example' => 'Anthropic production'],
        )]
        #[Assert\Length(min: 1, max: 255)]
        public string $name,

        #[ApiProperty(
            description: 'Type of the AI provider. The type can not be changed after creation.',
            writable: false,
            openapiContext: [
                'example' => AiProviderTypeEnum::Anthropic->value,
                'enum' => [
                    AiProviderTypeEnum::Anthropic->value,
                    AiProviderTypeEnum::OpenAi->value,
                    AiProviderTypeEnum::Mistral->value,
                    AiProviderTypeEnum::Google->value,
                    AiProviderTypeEnum::Bedrock->value,
                    AiProviderTypeEnum::OpenAiCompatible->value,
                ],
            ],
        )]
        public string $type,

        #[ApiProperty(
            description: 'Base URL of the AI provider API. Only customizable for OpenAI-compatible and '
                . 'Amazon Bedrock providers (for Bedrock, the Mantle endpoint of an AWS region); for the '
                . 'other provider types the official endpoint is enforced and any provided value is '
                . 'ignored.',
            openapiContext: ['example' => 'https://api.anthropic.com'],
        )]
        #[Assert\Length(min: 1, max: 2048)]
        #[Assert\Url(requireTld: false)]
        public string $endpointUrl,

        #[ApiProperty(
            description: 'Model used by AI features for this provider',
            openapiContext: ['example' => 'claude-sonnet-5-5'],
        )]
        #[Assert\Length(min: 1, max: 255)]
        public string $defaultModel,

        #[ApiProperty(
            description: 'Model used by AI features requesting the fast tier. '
                . 'Defaults to the default model when not set.',
            openapiContext: ['example' => 'claude-haiku-5-5'],
        )]
        #[Assert\Length(min: 1, max: 255)]
        public ?string $fastModel,

        #[ApiProperty(
            description: 'How much the default model may reason before it answers: "minimal" turns its reasoning as '
                . 'far down as the model allows, "default" sends no setting and lets the model reason as it does by '
                . 'default.',
            openapiContext: [
                'example' => ReasoningModeEnum::Minimal->value,
                'enum' => [ReasoningModeEnum::Minimal->value, ReasoningModeEnum::Default->value],
            ],
        )]
        #[Assert\Choice(callback: [ReasoningModeEnum::class, 'values'])]
        public string $defaultModelReasoning,

        #[ApiProperty(
            description: 'How much the fast model may reason before it answers, like default_model_reasoning. '
                . 'Without a fast model, the fast tier follows default_model_reasoning.',
            openapiContext: [
                'example' => ReasoningModeEnum::Minimal->value,
                'enum' => [ReasoningModeEnum::Minimal->value, ReasoningModeEnum::Default->value],
            ],
        )]
        #[Assert\Choice(callback: [ReasoningModeEnum::class, 'values'])]
        public string $fastModelReasoning,

        #[ApiProperty(
            description: 'Description of the AI provider configuration',
        )]
        #[Assert\Length(min: 1, max: 65535)]
        public ?string $description,

        #[ApiProperty(
            description: 'Whether this provider is enabled. At most one provider is enabled at a '
                . 'time, and it is the one used by AI features: enabling a provider disables the '
                . 'currently enabled one. When no provider is enabled, AI features are unavailable.',
        )]
        public bool $isActivated,

        #[ApiProperty(
            description: 'API token used to authenticate against the AI provider. '
                . 'This field is write-only: it is never returned by the API. '
                . 'Omit it to keep the current token.',
            readable: false,
            openapiContext: ['example' => 'sk-...'],
        )]
        #[Assert\Length(min: 1, max: 4096)]
        #[Assert\Regex(pattern: '/^secret::/', message: 'The API token cannot be a vault reference.', match: false)]
        #[Sensitive]
        public ?string $apiToken = null,

        #[ApiProperty(
            description: 'ISO 4217 currency of the prices and spend limits. Required when any price '
                . 'or limit is set.',
            openapiContext: ['example' => 'USD'],
        )]
        #[Assert\Length(min: 3, max: 3)]
        public ?string $currency = null,

        #[ApiProperty(description: 'Price per 1M input tokens for the default model tier')]
        #[Assert\PositiveOrZero]
        public ?float $priceDefaultInput = null,

        #[ApiProperty(description: 'Price per 1M output tokens for the default model tier')]
        #[Assert\PositiveOrZero]
        public ?float $priceDefaultOutput = null,

        #[ApiProperty(description: 'Price per 1M input tokens for the fast model tier')]
        #[Assert\PositiveOrZero]
        public ?float $priceFastInput = null,

        #[ApiProperty(description: 'Price per 1M output tokens for the fast model tier')]
        #[Assert\PositiveOrZero]
        public ?float $priceFastOutput = null,

        #[ApiProperty(description: 'Daily spend limit in the configured currency. Requires prices to be set.')]
        #[Assert\Positive]
        public ?float $limitDaily = null,

        #[ApiProperty(description: 'Monthly spend limit in the configured currency. Requires prices to be set.')]
        #[Assert\Positive]
        public ?float $limitMonthly = null,

        #[ApiProperty(
            description: 'Whether an API token is stored. Only an OpenAI-compatible server that needs none '
                . 'can be without one.',
            writable: false,
        )]
        public bool $hasApiToken = true,

        #[ApiProperty(
            description: 'Set to true to remove the stored API token, for an OpenAI-compatible server that needs '
                . 'none (refused for the other types). Ignored when a new api_token is given. Leaving api_token out '
                . 'never removes the token.',
            readable: false,
        )]
        public bool $removeApiToken = false,
    ) {
    }
}
