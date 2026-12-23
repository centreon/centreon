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
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvided;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An `all…` flag includes every target of its type, those created later too: the ids of that type are then ignored.
 * Every key is optional: a key left out leaves the property untouched. None can be null.
 *
 * Do not add a `resourceAccessId` property here: it would flip a missing-resource-access 404 into a 422 via
 * InvalidReferenceExceptionListener.
 */
final readonly class PatchResourceAccessInput
{
    /**
     * @param ?list<int> $accessGroupIds
     * @param ?list<int> $hostIds
     * @param ?list<int> $hostGroupIds
     * @param ?list<int> $excludedHostIds
     * @param ?list<int> $serviceGroupIds
     * @param ?list<int> $metaServiceIds
     * @param ?list<int> $imageFolderIds
     * @param ?list<int> $pollerIds
     * @param ?list<int> $hostCategoryIds
     * @param ?list<int> $serviceCategoryIds
     */
    public function __construct(
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\NotBlank(allowNull: true, normalizer: 'trim'),
            new Assert\Length(max: ResourceAccessName::MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateResourceAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $name = null,
        #[NotNullWhenProvided]
        #[Assert\Sequentially([
            new Assert\Length(max: ResourceAccess::DESCRIPTION_MAX_LENGTH, normalizer: 'trim'),
            new Assert\Regex(pattern: ResourceAccessName::FORBIDDEN_CHARACTERS_PATTERN, message: CreateResourceAccessInput::FORBIDDEN_CHARACTERS_MESSAGE, match: false, normalizer: 'trim'),
        ])]
        public ?string $description = null,
        #[NotNullWhenProvided]
        #[Assert\Length(max: ResourceAccess::COMMENT_MAX_BYTES, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $comment = null,
        #[NotNullWhenProvided]
        public ?bool $activated = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $accessGroupIds = null,
        #[NotNullWhenProvided]
        public ?bool $allHosts = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $hostIds = null,
        #[NotNullWhenProvided]
        public ?bool $allHostGroups = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $hostGroupIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $excludedHostIds = null,
        #[NotNullWhenProvided]
        public ?bool $allServiceGroups = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $serviceGroupIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $metaServiceIds = null,
        #[NotNullWhenProvided]
        public ?bool $allImageFolders = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $imageFolderIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $pollerIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $hostCategoryIds = null,
        #[NotNullWhenProvided]
        #[IdList]
        #[Assert\Count(max: CreateResourceAccessInput::MAX_LINKS)]
        public ?array $serviceCategoryIds = null,
    ) {
    }

    /**
     * @return array<string, list<int>> by the value of the type, those left out excepted
     */
    public function targetIds(): array
    {
        return array_filter([
            ResourceAccessTargetTypeEnum::Host->value => $this->hostIds,
            ResourceAccessTargetTypeEnum::HostGroup->value => $this->hostGroupIds,
            ResourceAccessTargetTypeEnum::ExcludedHost->value => $this->excludedHostIds,
            ResourceAccessTargetTypeEnum::ServiceGroup->value => $this->serviceGroupIds,
            ResourceAccessTargetTypeEnum::MetaService->value => $this->metaServiceIds,
            ResourceAccessTargetTypeEnum::ImageFolder->value => $this->imageFolderIds,
            ResourceAccessTargetTypeEnum::Poller->value => $this->pollerIds,
            ResourceAccessTargetTypeEnum::HostCategory->value => $this->hostCategoryIds,
            ResourceAccessTargetTypeEnum::ServiceCategory->value => $this->serviceCategoryIds,
        ], static fn (?array $value): bool => $value !== null);
    }

    /**
     * @return array<string, bool> by the value of the type, those left out excepted
     */
    public function includesAll(): array
    {
        return array_filter([
            ResourceAccessTargetTypeEnum::Host->value => $this->allHosts,
            ResourceAccessTargetTypeEnum::HostGroup->value => $this->allHostGroups,
            ResourceAccessTargetTypeEnum::ServiceGroup->value => $this->allServiceGroups,
            ResourceAccessTargetTypeEnum::ImageFolder->value => $this->allImageFolders,
        ], static fn (?bool $value): bool => $value !== null);
    }
}
