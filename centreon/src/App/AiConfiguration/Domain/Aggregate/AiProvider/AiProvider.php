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

namespace App\AiConfiguration\Domain\Aggregate\AiProvider;

use App\AiConfiguration\Domain\Exception\InvalidAiProviderConfigurationException;
use App\Shared\Domain\Aggregate\AggregateRoot;

/**
 * @extends AggregateRoot<AiProviderId>
 */
final class AiProvider extends AggregateRoot
{
    /**
     * Rebuilds a provider as it is stored. Its endpoint and token are checked when
     * they are set (create()), not here: a rule tightened later must not
     * make a stored provider unreadable, and so impossible to fix or delete.
     */
    public function __construct(
        ?AiProviderId $id,
        private AiProviderName $name,
        private readonly AiProviderTypeEnum $type,
        private EndpointUrl $endpointUrl,
        private ?StoredApiToken $apiToken,
        private ModelName $defaultModel,
        private ?ModelName $fastModel,
        private ?AiProviderDescription $description,
        private bool $isActivated,
    ) {
        parent::__construct($id);
    }

    /**
     * @param StoredApiToken|null $apiToken null for a server that needs none, if the type allows it
     *
     * @throws InvalidAiProviderConfigurationException when the endpoint does not fit the type, or
     *                                                 the type needs a token and there is none
     */
    public static function create(
        AiProviderName $name,
        AiProviderTypeEnum $type,
        EndpointUrl $endpointUrl,
        ?StoredApiToken $apiToken,
        ModelName $defaultModel,
        ?ModelName $fastModel,
        ?AiProviderDescription $description,
        bool $isActivated,
    ): self {
        self::assertEndpointFitsType($type, $endpointUrl);
        if (! $apiToken instanceof StoredApiToken && $type->requiresApiToken()) {
            throw InvalidAiProviderConfigurationException::apiTokenRequired($type);
        }

        return new self(
            null,
            $name,
            $type,
            $endpointUrl,
            $apiToken,
            $defaultModel,
            $fastModel,
            $description,
            $isActivated,
        );
    }

    public function name(): AiProviderName
    {
        return $this->name;
    }

    public function type(): AiProviderTypeEnum
    {
        return $this->type;
    }

    public function endpointUrl(): EndpointUrl
    {
        return $this->endpointUrl;
    }

    /**
     * Null for a server that needs none.
     */
    public function apiToken(): ?StoredApiToken
    {
        return $this->apiToken;
    }

    public function defaultModel(): ModelName
    {
        return $this->defaultModel;
    }

    public function fastModel(): ?ModelName
    {
        return $this->fastModel;
    }

    public function description(): ?AiProviderDescription
    {
        return $this->description;
    }

    public function isActivated(): bool
    {
        return $this->isActivated;
    }

    /**
     * @throws InvalidAiProviderConfigurationException when the stored endpoint is one the rules of the type refuse
     */
    public function activate(): void
    {
        $this->usableEndpoint();
        $this->isActivated = true;
    }

    /**
     * The endpoint the provider sends to: the official one of a fixed-endpoint type, whatever is stored, the
     * stored one of the other types if the rules of the type still accept it.
     *
     * @throws InvalidAiProviderConfigurationException
     */
    public function usableEndpoint(): EndpointUrl
    {
        return $this->type->resolveEndpoint($this->endpointUrl->value);
    }

    public function deactivate(): void
    {
        $this->isActivated = false;
    }

    /**
     * @throws InvalidAiProviderConfigurationException
     */
    private static function assertEndpointFitsType(AiProviderTypeEnum $type, EndpointUrl $endpointUrl): void
    {
        if (! $type->resolveEndpoint($endpointUrl->value)->equals($endpointUrl)) {
            throw InvalidAiProviderConfigurationException::endpointNotAllowed($type);
        }
    }
}
