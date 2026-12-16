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

namespace App\AiConfiguration\Infrastructure\ApiPlatform\State\AiProvider;

use App\AiConfiguration\Domain\Model\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Usage\UsageSummary;
use App\AiConfiguration\Infrastructure\ApiPlatform\Resource\AiProvider\AiProviderCollectionOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<AiProvider, AiProviderCollectionOutput>
 */
final readonly class AiProviderCollectionOutputTransformer implements TransformerInterface
{
    public function transform(mixed $from): AiProviderCollectionOutput
    {
        return $this->transformWithUsage($from, new UsageSummary());
    }

    public function transformWithUsage(AiProvider $from, UsageSummary $usage): AiProviderCollectionOutput
    {
        return new AiProviderCollectionOutput(
            id: $from->id()->value,
            name: $from->name()->value,
            type: $from->type()->value,
            endpointUrl: $from->endpointUrl()->value,
            defaultModel: $from->defaultModel()->value,
            fastModel: $from->fastModel()?->value,
            defaultModelReasoning: $from->defaultModelReasoning()->value,
            fastModelReasoning: $from->fastModelReasoning()->value,
            description: $from->description()?->value,
            isActivated: $from->isActivated(),
            currency: $from->billing()->currency?->value,
            limitDaily: $from->billing()->limit?->daily,
            limitMonthly: $from->billing()->limit?->monthly,
            usedDaily: $usage->usedDaily,
            usedMonthly: $usage->usedMonthly,
        );
    }
}
