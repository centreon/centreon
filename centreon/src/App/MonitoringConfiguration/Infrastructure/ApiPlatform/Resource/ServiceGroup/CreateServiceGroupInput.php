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
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServices;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServiceTemplatePairs;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueServiceGroupName;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidGeoCoordinates;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use App\Shared\Infrastructure\Validator\Constraints\WhenPlatform;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateServiceGroupInput
{
    /**
     * @param list<int> $serviceIds
     * @param list<ServiceGroupServiceTemplateInput> $serviceTemplates
     * @param list<int> $resourceAccessRuleIds
     */
    public function __construct(
        #[ApiProperty(description: 'Trimmed; spaces become underscores. Unique among service groups, case-insensitively.')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: ServiceGroupName::MAX_LENGTH, normalizer: 'trim'),
            new NoControlCharacters(),
            new UniqueServiceGroupName(),
        ])]
        public ?string $name = null,

        #[ApiProperty(description: 'Trimmed.')]
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: ServiceGroupAlias::MAX_LENGTH, normalizer: 'trim'),
            new NoControlCharacters(),
        ])]
        public ?string $alias = null,

        #[ApiProperty(description: '"latitude,longitude"; each part is truncated to 6 decimals. Empty or null leaves it unset.')]
        #[Assert\When(expression: 'value !== null and value !== ""', constraints: [new ValidGeoCoordinates()])]
        public ?string $geoCoords = null,

        #[ApiProperty(description: 'At most 65535 bytes. Empty or null leaves it unset.')]
        #[Assert\Length(max: ServiceGroupComment::MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,

        public bool $activated = true,

        #[ApiProperty(description: 'Services linked to a host the user can see; each is stored on the lowest such host id.')]
        #[Assert\Sequentially([new IdList(), new SelectableServices()])]
        public array $serviceIds = [],

        #[ApiProperty(description: 'Service templates, each with a host template it is linked to.')]
        #[Assert\Valid]
        #[SelectableServiceTemplatePairs]
        public array $serviceTemplates = [],

        #[ApiProperty(description: 'Mandatory on a Cloud platform, where the rules give access to the group; ignored otherwise.')]
        #[WhenPlatform(forCloud: true, constraints: [
            new Assert\Count(min: 1, minMessage: 'At least one resource access rule is mandatory on a Cloud platform.'),
            new Assert\Sequentially([new IdList(), new AccessibleResourceAccessRules()]),
        ])]
        public array $resourceAccessRuleIds = [],
    ) {
    }
}
