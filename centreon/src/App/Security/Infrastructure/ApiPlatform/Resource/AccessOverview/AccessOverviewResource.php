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
use App\Security\Infrastructure\ApiPlatform\State\AccessOverview\GetAccessOverviewProvider;

#[ApiResource(
    shortName: 'AccessOverview',
    operations: [
        new Get(
            uriTemplate: '/administration/access_overview',
            normalizationContext: ['skip_null_values' => false],
            openapi: new Model\Operation(
                summary: 'Get what the access rules give, and to whom',
                description: 'The users are the enabled accounts that can sign in or call the API.',
            ),
            security: 'is_granted("' . AccessOverviewPermissionEnum::CanRead->value . '")',
            securityMessage: 'Only administrators can view what the access rules give',
            provider: GetAccessOverviewProvider::class,
        ),
    ],
)]
final readonly class AccessOverviewResource
{
    /**
     * @param list<PlatformUserOutput> $usersWithoutRule
     * @param list<MenuSectionOutput> $menuSections
     * @param list<SensitiveRightOutput> $sensitiveRights
     * @param list<AccessRuleOverviewOutput> $accessRules
     */
    public function __construct(
        public int $administratorsCount,
        #[ApiProperty(description: 'The users limited by at least one access rule')]
        public int $restrictedUsersCount,
        #[ApiProperty(description: 'They can sign in, and see nothing')]
        public int $usersWithoutRuleCount,
        #[ApiProperty(description: 'The first ones, by name')]
        public array $usersWithoutRule,
        #[ApiProperty(description: 'The monitored hosts')]
        public int $hostsCount,
        #[ApiProperty(description: 'When the resources that each rule gives were last computed; null when they never were')]
        public ?\DateTimeImmutable $calculatedAt,
        public array $menuSections,
        public array $sensitiveRights,
        public array $accessRules,
    ) {
    }
}
