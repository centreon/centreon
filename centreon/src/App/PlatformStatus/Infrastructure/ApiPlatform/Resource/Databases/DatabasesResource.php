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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\PlatformStatus\Domain\Security\DatabasesPermissionEnum;
use App\PlatformStatus\Infrastructure\ApiPlatform\State\Databases\GetDatabasesProvider;

#[ApiResource(
    shortName: 'Databases',
    operations: [
        new Get(
            uriTemplate: '/administration/databases',
            openapi: new Model\Operation(
                summary: 'Get the status of the databases',
                description: 'The sizes are in bytes. The sizes and the numbers of rows are the estimates of the database server.',
            ),
            security: 'is_granted("' . DatabasesPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view the status of the databases',
            provider: GetDatabasesProvider::class,
        ),
    ],
)]
final readonly class DatabasesResource
{
    /**
     * @param list<DatabaseServerOutput> $servers
     * @param list<DatabaseOutput> $databases
     * @param list<PartitionedTableOutput> $partitionedTables
     */
    public function __construct(
        #[ApiProperty(description: 'One when it holds both databases')]
        public array $servers,
        public array $databases,
        #[ApiProperty(description: 'The tables that are to be split by day, whether they are or not')]
        public array $partitionedTables,
    ) {
    }
}
