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
use App\Shared\Infrastructure\Validator\Constraints\ExclusiveKeys;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A key left out stays untouched; only the comment can be cleared with null.
 *
 * No `id` property: a missing category's 404 would become a 422. For the same reason, the name's uniqueness, which
 * needs the category's identity, is checked by the handler only.
 */
#[ExclusiveKeys([
    ['hostIds', 'hostIdsToAdd', 'hostIdsToRemove'],
    ['hostTemplateIds', 'hostTemplateIdsToAdd', 'hostTemplateIdsToRemove'],
])]
final readonly class PatchHostCategoryInput
{
    /**
     * @param list<int> $hostIds
     * @param list<int> $hostIdsToAdd
     * @param list<int> $hostIdsToRemove
     * @param list<int> $hostTemplateIds
     * @param list<int> $hostTemplateIdsToAdd
     * @param list<int> $hostTemplateIdsToRemove
     */
    public function __construct(
        #[ApiProperty(description: 'Trailing backslashes are dropped, then the value is trimmed and its spaces become underscores. Unique among host categories and severities, case-insensitively.')]
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: [HostCategoryName::class, 'normalize']),
            new Assert\Length(max: HostCategoryName::MAX_LENGTH, normalizer: [HostCategoryName::class, 'normalize']),
            new NoControlCharacters(),
        ])]
        public ?string $name = null,

        #[ApiProperty(description: 'Trailing backslashes are dropped, then the value is trimmed.')]
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: [HostCategoryAlias::class, 'normalize']),
            new Assert\Length(max: HostCategoryAlias::MAX_LENGTH, normalizer: [HostCategoryAlias::class, 'normalize']),
            new NoControlCharacters(),
        ])]
        public ?string $alias = null,

        #[ApiProperty(description: 'At most 65535 bytes. Empty or null unsets it.')]
        #[Assert\Length(max: HostCategoryComment::MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,

        #[ApiProperty(description: 'Sent alone, enables or disables the category.')]
        #[NotNullWhenProvided]
        public ?bool $activated = null,

        #[ApiProperty(description: 'Replaces the hosts the user can see; the others stay linked. Only one of this, the "_to_add" and the "_to_remove" keys can be sent.')]
        #[Assert\Sequentially([new IdList(), new AccessibleHosts()])]
        public array $hostIds = [],

        #[ApiProperty(description: 'Hosts the user can see.')]
        #[Assert\Sequentially([new IdList(), new AccessibleHosts()])]
        public array $hostIdsToAdd = [],

        #[ApiProperty(description: 'The hosts the user cannot see stay linked.')]
        #[IdList]
        public array $hostIdsToRemove = [],

        #[ApiProperty(description: 'Replaces the host templates. Only one of this, the "_to_add" and the "_to_remove" keys can be sent.')]
        #[Assert\Sequentially([new IdList(), new ExistingHostTemplates()])]
        public array $hostTemplateIds = [],

        #[Assert\Sequentially([new IdList(), new ExistingHostTemplates()])]
        public array $hostTemplateIdsToAdd = [],

        #[IdList]
        public array $hostTemplateIdsToRemove = [],
    ) {
    }
}
