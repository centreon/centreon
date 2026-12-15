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

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderDescription;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\Billing;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ReasoningModeEnum;
use App\Shared\Domain\Logging\Attribute\Sensitive;

final readonly class CreateAiProviderCommand
{
    public function __construct(
        public AiProviderName $name,
        public AiProviderTypeEnum $type,
        // null for a server that needs none, if the type allows it
        #[Sensitive]
        public ?ApiToken $apiToken,
        public EndpointUrl $endpointUrl,
        public ModelName $defaultModel,
        public ?ModelName $fastModel,
        public ?AiProviderDescription $description,
        public bool $isActivated,
        public int $creatorId,
        public Billing $billing = new Billing(),
        public ReasoningModeEnum $defaultModelReasoning = ReasoningModeEnum::Minimal,
        public ReasoningModeEnum $fastModelReasoning = ReasoningModeEnum::Minimal,
    ) {
    }
}
