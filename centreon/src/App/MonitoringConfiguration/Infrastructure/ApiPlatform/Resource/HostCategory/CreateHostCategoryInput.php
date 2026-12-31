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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory;

use ApiPlatform\Metadata\ApiProperty;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleHosts;
use App\MonitoringConfiguration\Infrastructure\Validator\ExistingHostTemplates;
use App\MonitoringConfiguration\Infrastructure\Validator\NoControlCharacters;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueHostCategoryName;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateHostCategoryInput
{
    /**
     * @param list<int> $hostIds
     * @param list<int> $hostTemplateIds
     */
    public function __construct(
        #[ApiProperty(description: 'Trailing backslashes are dropped, then the value is trimmed and its spaces become underscores. Unique among host categories and severities, case-insensitively.')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: [HostCategoryName::class, 'normalize']),
            new Assert\Length(max: HostCategoryName::MAX_LENGTH, normalizer: [HostCategoryName::class, 'normalize']),
            new NoControlCharacters(),
            new UniqueHostCategoryName(),
        ])]
        public ?string $name = null,

        #[ApiProperty(description: 'Trailing backslashes are dropped, then the value is trimmed.')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: [HostCategoryAlias::class, 'normalize']),
            new Assert\Length(max: HostCategoryAlias::MAX_LENGTH, normalizer: [HostCategoryAlias::class, 'normalize']),
            new NoControlCharacters(),
        ])]
        public ?string $alias = null,

        #[ApiProperty(description: 'At most 65535 bytes. Empty or null leaves it unset.')]
        #[Assert\Length(max: HostCategoryComment::MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,

        public bool $activated = true,

        #[ApiProperty(description: 'Hosts the user can see.')]
        #[Assert\Sequentially([new IdList(), new AccessibleHosts()])]
        public array $hostIds = [],

        #[Assert\Sequentially([new IdList(), new ExistingHostTemplates()])]
        public array $hostTemplateIds = [],
    ) {
    }
}
