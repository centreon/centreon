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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess;

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An `all…` flag includes every target of its type, those created later too: the ids of that type are then ignored.
 * The name and the description are trimmed. The uniqueness of the name and the existence of the access groups and
 * of the targets are checked by the command handler, as they need the stored ones.
 */
final readonly class CreateResourceAccessInput
{
    public const MAX_LINKS = 10000;
    public const FORBIDDEN_CHARACTERS_MESSAGE = 'This value must not contain "<", ">" nor control characters.';

    /**
     * @param list<int> $accessGroupIds
     * @param list<int> $hostIds
     * @param list<int> $hostGroupIds
     * @param list<int> $excludedHostIds
     * @param list<int> $serviceGroupIds
     * @param list<int> $metaServiceIds
     * @param list<int> $imageFolderIds
     * @param list<int> $pollerIds
     * @param list<int> $hostCategoryIds
     * @param list<int> $serviceCategoryIds
     */
    public function __construct(
        #[Assert\Sequentially([
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: ResourceAccessName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $name,
        #[Assert\Sequentially([
            new Assert\Length(max: ResourceAccess::DESCRIPTION_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: self::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public string $description = '',
        #[Assert\Length(max: ResourceAccess::COMMENT_MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public string $comment = '',
        public bool $activated = true,
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $accessGroupIds = [],
        public bool $allHosts = false,
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $hostIds = [],
        public bool $allHostGroups = false,
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $hostGroupIds = [],
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $excludedHostIds = [],
        public bool $allServiceGroups = false,
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $serviceGroupIds = [],
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $metaServiceIds = [],
        public bool $allImageFolders = true,
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $imageFolderIds = [],
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $pollerIds = [],
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $hostCategoryIds = [],
        #[IdList]
        #[Assert\Count(max: self::MAX_LINKS)]
        public array $serviceCategoryIds = [],
    ) {
    }

    /**
     * @return array<string, list<int>> by the value of the type
     */
    public function targetIds(): array
    {
        return [
            ResourceAccessTargetTypeEnum::Host->value => $this->hostIds,
            ResourceAccessTargetTypeEnum::HostGroup->value => $this->hostGroupIds,
            ResourceAccessTargetTypeEnum::ExcludedHost->value => $this->excludedHostIds,
            ResourceAccessTargetTypeEnum::ServiceGroup->value => $this->serviceGroupIds,
            ResourceAccessTargetTypeEnum::MetaService->value => $this->metaServiceIds,
            ResourceAccessTargetTypeEnum::ImageFolder->value => $this->imageFolderIds,
            ResourceAccessTargetTypeEnum::Poller->value => $this->pollerIds,
            ResourceAccessTargetTypeEnum::HostCategory->value => $this->hostCategoryIds,
            ResourceAccessTargetTypeEnum::ServiceCategory->value => $this->serviceCategoryIds,
        ];
    }

    /**
     * @return array<string, bool> by the value of the type
     */
    public function includesAll(): array
    {
        return [
            ResourceAccessTargetTypeEnum::Host->value => $this->allHosts,
            ResourceAccessTargetTypeEnum::HostGroup->value => $this->allHostGroups,
            ResourceAccessTargetTypeEnum::ServiceGroup->value => $this->allServiceGroups,
            ResourceAccessTargetTypeEnum::ImageFolder->value => $this->allImageFolders,
        ];
    }
}
