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

namespace App\Security\Infrastructure\ApiPlatform\Resource\AccessOverview;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\Security\Domain\Security\AccessOverviewPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\State\AccessOverview\GetUserAccessProvider;

#[ApiResource(
    shortName: 'UserAccess',
    operations: [
        new Get(
            uriTemplate: '/administration/access_overview/users/{id}',
            requirements: ['id' => '[1-9]\d{0,9}'],
            normalizationContext: ['skip_null_values' => false],
            openapi: new Model\Operation(
                summary: 'Get what a user sees and does, and the access rules it comes from',
            ),
            security: 'is_granted("' . AccessOverviewPermissionEnum::CanRead->value . '")',
            securityMessage: 'Only administrators can view what a user has access to',
            provider: GetUserAccessProvider::class,
        ),
    ],
)]
final readonly class UserAccessResource
{
    /**
     * @param list<SectionRightsOutput> $sections
     * @param list<AccessSourceOutput> $accessRules
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        #[ApiProperty(description: 'An administrator has every right: no access rule applies')]
        public bool $isAdministrator,
        public int $hostsCount,
        public int $actionsCount,
        #[ApiProperty(description: 'The sections of the menu with a page that opens')]
        public array $sections,
        #[ApiProperty(description: 'Several times the same one when several links lead to it')]
        public array $accessRules,
    ) {
    }
}
