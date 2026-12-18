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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup;

use ApiPlatform\Metadata\ApiProperty;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleResourceAccessRules;
use App\MonitoringConfiguration\Infrastructure\Validator\NoControlCharacters;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableOrShownServices;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidGeoCoordinates;
use App\Shared\Infrastructure\Validator\Constraints\ExclusiveKeys;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use App\Shared\Infrastructure\Validator\Constraints\WhenPlatform;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A key left out stays untouched, null clears it; non-nullable keys carry {@see NotNullWhenProvided}.
 *
 * No `id` property: a missing group's 404 would become a 422. For the same reason, the name's uniqueness, which
 * needs the group's identity, is checked by the handler only.
 */
#[ExclusiveKeys([
    ['serviceIds', 'serviceIdsToAdd', 'serviceIdsToRemove'],
    ['serviceTemplates', 'serviceTemplatesToAdd', 'serviceTemplatesToRemove'],
])]
#[WhenPlatform(forCloud: true, constraints: [
    new ExclusiveKeys([['resourceAccessRuleIds', 'resourceAccessRuleIdsToAdd', 'resourceAccessRuleIdsToRemove']]),
])]
final readonly class PatchServiceGroupInput
{
    /**
     * @param list<int> $serviceIds
     * @param list<int> $serviceIdsToAdd
     * @param list<int> $serviceIdsToRemove
     * @param list<ServiceGroupServiceTemplateInput> $serviceTemplates
     * @param list<ServiceGroupServiceTemplateInput> $serviceTemplatesToAdd
     * @param list<ServiceGroupServiceTemplateInput> $serviceTemplatesToRemove
     * @param ?list<int> $resourceAccessRuleIds
     * @param ?list<int> $resourceAccessRuleIdsToAdd
     * @param ?list<int> $resourceAccessRuleIdsToRemove
     */
    public function __construct(
        #[ApiProperty(description: 'Trimmed; spaces become underscores. Unique among service groups, case-insensitively.')]
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: ServiceGroupName::MAX_LENGTH, normalizer: 'trim'),
            new NoControlCharacters(),
        ])]
        public ?string $name = null,

        #[ApiProperty(description: 'Trimmed.')]
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: ServiceGroupAlias::MAX_LENGTH, normalizer: 'trim'),
            new NoControlCharacters(),
        ])]
        public ?string $alias = null,

        #[ApiProperty(description: '"latitude,longitude"; each part is truncated to 6 decimals. Empty or null unsets it.')]
        #[Assert\When(expression: 'value !== null and value !== ""', constraints: [new ValidGeoCoordinates()])]
        public ?string $geoCoords = null,

        #[ApiProperty(description: 'At most 65535 bytes. Empty or null unsets it.')]
        #[Assert\Length(max: ServiceGroupComment::MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,

        #[ApiProperty(description: 'Sent alone, enables or disables the group.')]
        #[NotNullWhenProvided]
        public ?bool $activated = null,

        #[ApiProperty(description: 'Replaces the services the user can see in the group; the others are kept. A service the group shows is kept as is. Only one of this, the "_to_add" and the "_to_remove" keys can be sent.')]
        #[Assert\Sequentially([new IdList(), new SelectableOrShownServices()])]
        public array $serviceIds = [],

        #[ApiProperty(description: 'Each new service is linked with its host.')]
        #[Assert\Sequentially([new IdList(), new SelectableOrShownServices()])]
        public array $serviceIdsToAdd = [],

        #[ApiProperty(description: 'Services the user can see in the group.')]
        #[IdList]
        public array $serviceIdsToRemove = [],

        #[ApiProperty(description: 'Replaces the service templates the group shows; a new one must be linked to its host template. Only one of this, the "_to_add" and the "_to_remove" keys can be sent.')]
        #[Assert\Valid]
        public array $serviceTemplates = [],

        #[Assert\Valid]
        public array $serviceTemplatesToAdd = [],

        #[Assert\Valid]
        public array $serviceTemplatesToRemove = [],

        #[ApiProperty(description: 'Cloud platform only, ignored otherwise. Replaces the rules the user can see; the others are kept, and at least one remains. A rule granting all service groups cannot be left out. Only one of this, the "_to_add" and the "_to_remove" keys can be sent.')]
        #[WhenPlatform(forCloud: true, constraints: [
            new NotNullWhenProvided(),
            new Assert\Sequentially([new IdList(), new AccessibleResourceAccessRules()]),
        ])]
        public ?array $resourceAccessRuleIds = null,

        #[ApiProperty(description: 'Cloud platform only, ignored otherwise.')]
        #[WhenPlatform(forCloud: true, constraints: [
            new NotNullWhenProvided(),
            new Assert\Sequentially([new IdList(), new AccessibleResourceAccessRules()]),
        ])]
        public ?array $resourceAccessRuleIdsToAdd = null,

        #[ApiProperty(description: 'Cloud platform only, ignored otherwise. Rules the user can see in the group, except a rule granting all service groups.')]
        #[WhenPlatform(forCloud: true, constraints: [
            new NotNullWhenProvided(),
            new Assert\Sequentially([new IdList(), new AccessibleResourceAccessRules()]),
        ])]
        public ?array $resourceAccessRuleIdsToRemove = null,
    ) {
    }
}
