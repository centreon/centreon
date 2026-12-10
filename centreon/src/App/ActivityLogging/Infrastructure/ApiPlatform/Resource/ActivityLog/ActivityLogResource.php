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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\OpenApi\Model;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Security\ActivityLogPermissionEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\GetActivityLogChangesProvider;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ListActivityLogActorsProvider;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ListActivityLogsProvider;

#[ApiResource(
    shortName: 'ActivityLog',
    operations: [
        new GetCollection(
            uriTemplate: '/administration/activity-logs',
            openapi: new Model\Operation(
                description: 'Lists the configuration changes, most recent first. Pages are numbered and carry no total: a full page links to the next one.',
                parameters: [
                    new Model\Parameter(
                        name: 'object_name[lk]',
                        in: 'query',
                        description: 'Logs whose object name contains this text, case-insensitive',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'actor_id[]',
                        in: 'query',
                        description: 'Logs made by any of these contacts',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1]],
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'target_type[]',
                        in: 'query',
                        description: 'Logs of objects of any of these types',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ListActivityLogsProvider::FILTERABLE_TARGET_TYPES]],
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'target_id',
                        in: 'query',
                        description: 'Logs of the objects with this id',
                        required: false,
                        schema: ['type' => 'integer', 'minimum' => 1],
                    ),
                    new Model\Parameter(
                        name: 'action[]',
                        in: 'query',
                        description: 'Logs of any of these actions',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ListActivityLogsProvider::FILTERABLE_ACTIONS]],
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'date[from]',
                        in: 'query',
                        description: 'Logs recorded at or after this ISO 8601 date-time (server time zone when no offset is given)',
                        required: false,
                        schema: ['type' => 'string', 'format' => 'date-time'],
                    ),
                    new Model\Parameter(
                        name: 'date[to]',
                        in: 'query',
                        description: 'Logs recorded at or before this ISO 8601 date-time (server time zone when no offset is given)',
                        required: false,
                        schema: ['type' => 'string', 'format' => 'date-time'],
                    ),
                    new Model\Parameter(
                        name: 'sort',
                        in: 'query',
                        description: 'Sort by date (e.g. `sort[date]=asc`); most recent first by default',
                        required: false,
                        style: 'deepObject',
                        explode: true,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'date' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                    ),
                ],
            ),
            security: 'is_granted("' . ActivityLogPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to list activity logs',
            itemUriTemplate: '/administration/activity-logs/{id}',
            provider: ListActivityLogsProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/administration/activity-logs/actors',
            openapi: false,
            paginationEnabled: false,
            security: 'is_granted("' . ActivityLogPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to list activity logs',
            output: ActivityLogActorOutput::class,
            provider: ListActivityLogActorsProvider::class,
        ),
        new Get(
            uriTemplate: '/administration/activity-logs/{id}/changes',
            requirements: ['id' => '[1-9]\d*'],
            openapi: new Model\Operation(
                description: 'Lists the fields one configuration change modified, in the order they were recorded, each with its value before and after. Secret values are masked, an empty value is absent. The target links to its configuration page while it still exists.',
            ),
            security: 'is_granted("' . ActivityLogPermissionEnum::CanRead->value . '")',
            securityMessage: 'You are not allowed to view activity logs',
            output: ActivityLogChangesOutput::class,
            provider: GetActivityLogChangesProvider::class,
        ),
        new NotExposed(
            uriTemplate: '/administration/activity-logs/{id}',
            requirements: ['id' => '\d+'],
        ),
    ],
)]
final readonly class ActivityLogResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public \DateTimeImmutable $date,
        #[ApiProperty(schema: ['type' => 'string', 'enum' => ListActivityLogsProvider::FILTERABLE_ACTIONS])]
        public ActionEnum $action,
        public ActivityLogTargetOutput $target,
        public ?ActivityLogActorOutput $actor = null,
    ) {
    }
}
