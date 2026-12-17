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
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderTypeEnum;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Models to look up published prices for, to prefill the form.
 */
final class ModelPricesInput
{
    public function __construct(
        #[ApiProperty(description: 'Provider type, to resolve the catalog provider-prefixed keys', openapiContext: ['example' => 'mistral'])]
        #[Assert\Choice(callback: [AiProviderTypeEnum::class, 'values'])]
        public string $type,

        #[ApiProperty(description: 'Default model name to look up', openapiContext: ['example' => 'gpt-4o'])]
        #[Assert\Length(min: 1, max: 255)]
        public string $defaultModel,

        #[ApiProperty(description: 'Fast model name to look up', openapiContext: ['example' => 'gpt-4o-mini'])]
        #[Assert\Length(min: 1, max: 255)]
        public ?string $fastModel = null,
    ) {
    }
}
