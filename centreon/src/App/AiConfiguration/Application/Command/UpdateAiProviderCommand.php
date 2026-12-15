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

namespace App\AiConfiguration\Application\Command;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderDescription;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Billing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ReasoningModeEnum;
use App\Shared\Domain\Logging\Attribute\Sensitive;
use Webmozart\Assert\Assert;

final readonly class UpdateAiProviderCommand
{
    /**
     * @param list<UpdatableAiProviderFieldEnum> $sentFields the fields the request sent; see mergedEndpointUrl()
     */
    public function __construct(
        public AiProviderId $id,
        public AiProviderName $name,
        public EndpointUrl $endpointUrl,
        /** A null token means "keep the current token". */
        #[Sensitive]
        public ?ApiToken $apiToken,
        public ModelName $defaultModel,
        public ?ModelName $fastModel,
        public ReasoningModeEnum $defaultModelReasoning,
        public ReasoningModeEnum $fastModelReasoning,
        public ?AiProviderDescription $description,
        public bool $isActivated,
        public int $updatedBy,
        public Billing $billing,
        /** Remove the stored token (a type whose token is optional), unless a new one is given. */
        public bool $removeApiToken,
        public array $sentFields,
    ) {
        Assert::isList($sentFields);
    }

    /**
     * The same command, with the fields it does not send taken from the provider as stored.
     */
    public function mergedOver(AiProvider $aiProvider): self
    {
        Assert::same($aiProvider->id()->value, $this->id->value, 'The command is merged over another provider.');

        return new self(
            id: $this->id,
            name: $this->sends(UpdatableAiProviderFieldEnum::Name) ? $this->name : $aiProvider->name(),
            endpointUrl: $this->mergedEndpointUrl($aiProvider),
            apiToken: $this->apiToken,
            defaultModel: $this->sends(UpdatableAiProviderFieldEnum::DefaultModel) ? $this->defaultModel : $aiProvider->defaultModel(),
            fastModel: $this->sends(UpdatableAiProviderFieldEnum::FastModel) ? $this->fastModel : $aiProvider->fastModel(),
            defaultModelReasoning: $this->sends(UpdatableAiProviderFieldEnum::DefaultModelReasoning)
                ? $this->defaultModelReasoning
                : $aiProvider->defaultModelReasoning(),
            fastModelReasoning: $this->sends(UpdatableAiProviderFieldEnum::FastModelReasoning)
                ? $this->fastModelReasoning
                : $aiProvider->fastModelReasoning(),
            description: $this->sends(UpdatableAiProviderFieldEnum::Description) ? $this->description : $aiProvider->description(),
            isActivated: $this->sends(UpdatableAiProviderFieldEnum::IsActivated) ? $this->isActivated : $aiProvider->isActivated(),
            updatedBy: $this->updatedBy,
            billing: $this->sends(UpdatableAiProviderFieldEnum::Billing) ? $this->billing : $aiProvider->billing(),
            removeApiToken: $this->removeApiToken,
            sentFields: UpdatableAiProviderFieldEnum::cases(),
        );
    }

    /**
     * A new token sent without an endpoint goes to the official endpoint of a fixed-endpoint type,
     * replacing a stale stored endpoint.
     */
    private function mergedEndpointUrl(AiProvider $aiProvider): EndpointUrl
    {
        if ($this->sends(UpdatableAiProviderFieldEnum::EndpointUrl)) {
            return $this->endpointUrl;
        }

        return $this->apiToken instanceof ApiToken
            ? $aiProvider->type()->defaultEndpointUrl() ?? $aiProvider->endpointUrl()
            : $aiProvider->endpointUrl();
    }

    private function sends(UpdatableAiProviderFieldEnum $field): bool
    {
        return \in_array($field, $this->sentFields, true);
    }
}
