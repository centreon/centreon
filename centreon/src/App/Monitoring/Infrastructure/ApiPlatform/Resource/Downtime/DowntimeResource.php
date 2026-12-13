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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Security\DowntimeActionEnum;
use App\Monitoring\Domain\Security\DowntimePermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\HostChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\ServiceChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\CancelDowntimeProcessor;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\GetDowntimeProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\ListDowntimeGroupChoicesProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\ListDowntimesProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\Downtime\ScheduleDowntimesProcessor;
use App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource\ListHostChoicesProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource\ListServiceChoicesProvider;
use App\Security\Domain\Security\ApiAccessPermissionEnum;

/**
 * The downtimes of hosts and services: scheduled maintenance windows during which their alerts and notifications
 * are suspended. Scheduling and cancelling are asynchronous: the request answers 202 once the engines are asked,
 * and the change shows in the listing once the broker has stored it.
 *
 * Every operation is a realtime one: called with an API token, it also needs the contact's "Reach API Realtime"
 * right, see RealtimeApiAccessVoter.
 */
#[ApiResource(
    shortName: 'Downtime',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/downtimes',
            provider: ListDowntimesProvider::class,
            itemUriTemplate: '/monitoring/downtimes/{id}',
            openapi: new Model\Operation(
                summary: 'List the downtimes',
                description: 'Only the downtimes of the hosts and services the user may see are listed. By default, only the scheduled and in progress downtimes, latest start first.',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list downtimes. ' . self::REALTIME_API_NOTE),
                ],
                parameters: [
                    new Model\Parameter('search', 'query', 'Plain text: keeps the downtimes whose host name, service name, author or comment contains it', schema: ['type' => 'string']),
                    new Model\Parameter('host_name[lk]', 'query', 'Keeps the downtimes whose host name contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('service_name[lk]', 'query', 'Keeps the downtimes whose service name contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('author[lk]', 'query', 'Keeps the downtimes whose author contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('comment[lk]', 'query', 'Keeps the downtimes whose comment contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('type', 'query', 'Keeps the downtimes of hosts or of services', schema: ['type' => 'string', 'enum' => ['host', 'service']]),
                    new Model\Parameter('status', 'query', 'Comma-separated list of the statuses to keep, among scheduled, in_progress, finished and cancelled. Default: scheduled,in_progress', schema: ['type' => 'string', 'example' => 'scheduled,in_progress']),
                    new Model\Parameter('recurrent', 'query', 'Keeps the downtimes a recurrent downtime scheduled (true), or the others (false)', schema: ['type' => 'boolean']),
                    new Model\Parameter('sort[start_time]', 'query', 'Sort by start time', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[end_time]', 'query', 'Sort by end time', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[entry_time]', 'query', 'Sort by entry time', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[host_name]', 'query', 'Sort by host name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[service_name]', 'query', 'Sort by service name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[author]', 'query', 'Sort by author', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and (
                    is_granted("' . DowntimePermissionEnum::CanRead->value . '") or
                    is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '")
                )',
            securityMessage: 'You are not allowed to list downtimes',
        ),
        // The downtime form's selectors, kept out of the OpenAPI documentation: no stability guarantee.
        new GetCollection(
            uriTemplate: '/monitoring/downtimes/hosts',
            description: 'Forbidden without the right to schedule host downtimes. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: HostChoiceOutput::class,
            provider: ListHostChoicesProvider::class,
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . DowntimePermissionEnum::CanScheduleHostDowntimes->value . '")',
            securityMessage: 'You are not allowed to schedule host downtimes',
        ),
        new GetCollection(
            uriTemplate: '/monitoring/downtimes/services',
            description: 'Forbidden without the right to schedule service downtimes. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: ServiceChoiceOutput::class,
            provider: ListServiceChoicesProvider::class,
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . DowntimePermissionEnum::CanScheduleServiceDowntimes->value . '")',
            securityMessage: 'You are not allowed to schedule service downtimes',
        ),
        new GetCollection(
            uriTemplate: '/monitoring/downtimes/host-groups',
            description: 'Forbidden without the right to schedule host downtimes. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: DowntimeGroupChoiceOutput::class,
            provider: ListDowntimeGroupChoicesProvider::class,
            extraProperties: [ListDowntimeGroupChoicesProvider::GROUP_TYPE => MonitoredGroupTypeEnum::HostGroup->value],
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . DowntimePermissionEnum::CanScheduleHostDowntimes->value . '")',
            securityMessage: 'You are not allowed to schedule host downtimes',
        ),
        new GetCollection(
            uriTemplate: '/monitoring/downtimes/service-groups',
            description: 'Forbidden without the right to schedule service downtimes. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: DowntimeGroupChoiceOutput::class,
            provider: ListDowntimeGroupChoicesProvider::class,
            extraProperties: [ListDowntimeGroupChoicesProvider::GROUP_TYPE => MonitoredGroupTypeEnum::ServiceGroup->value],
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . DowntimePermissionEnum::CanScheduleServiceDowntimes->value . '")',
            securityMessage: 'You are not allowed to schedule service downtimes',
        ),
        new GetCollection(
            uriTemplate: '/monitoring/downtimes/pollers',
            description: 'Forbidden without the right to schedule host downtimes. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: DowntimeGroupChoiceOutput::class,
            provider: ListDowntimeGroupChoicesProvider::class,
            extraProperties: [ListDowntimeGroupChoicesProvider::GROUP_TYPE => MonitoredGroupTypeEnum::Poller->value],
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . DowntimePermissionEnum::CanScheduleHostDowntimes->value . '")',
            securityMessage: 'You are not allowed to schedule host downtimes',
        ),
        new Get(
            uriTemplate: '/monitoring/downtimes/{id}',
            requirements: ['id' => self::ID_REQUIREMENT],
            provider: GetDowntimeProvider::class,
            openapi: new Model\Operation(
                summary: 'Get a downtime',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view downtimes. ' . self::REALTIME_API_NOTE),
                    404 => new Model\Response('Downtime not found'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and (
                    is_granted("' . DowntimePermissionEnum::CanRead->value . '") or
                    is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '")
                )',
            securityMessage: 'You are not allowed to view downtimes',
        ),
        new Post(
            uriTemplate: '/monitoring/downtimes',
            status: 202,
            input: ScheduleDowntimesInput::class,
            output: false,
            processor: ScheduleDowntimesProcessor::class,
            openapi: new Model\Operation(
                summary: 'Schedule a downtime on hosts and services',
                description: 'The same downtime is scheduled on every host and service targeted, one by one or through host groups, service groups and pollers, or on none of them when one target is unknown or not accessible. Dates are ISO 8601, with their offset.',
                responses: [
                    202 => new Model\Response('The engines were asked to schedule the downtimes'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to schedule downtimes, or on these targets. ' . self::REALTIME_API_NOTE),
                    422 => new Model\Response('Invalid input'),
                    503 => new Model\Response('The commands could not be handed to the engines'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to schedule downtimes',
            securityPostValidation: 'is_granted("' . DowntimeActionEnum::Schedule->value . '", object)',
            securityPostValidationMessage: 'You are not allowed to schedule a downtime on these targets',
        ),
        new Delete(
            uriTemplate: '/monitoring/downtimes/{id}',
            requirements: ['id' => self::ID_REQUIREMENT],
            status: 202,
            output: false,
            provider: GetDowntimeProvider::class,
            processor: CancelDowntimeProcessor::class,
            openapi: new Model\Operation(
                summary: 'Cancel a downtime',
                description: 'Only a scheduled or in progress downtime can be cancelled.',
                responses: [
                    202 => new Model\Response('The engine was asked to cancel the downtime'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to cancel downtimes, or this downtime. ' . self::REALTIME_API_NOTE),
                    404 => new Model\Response('Downtime not found'),
                    409 => new Model\Response('The downtime cannot be cancelled: it is no longer scheduled or in progress, the poller that held it was deleted, or the engine never gave it an id'),
                    503 => new Model\Response('The command could not be handed to the engine'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . DowntimePermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to cancel downtimes',
            securityPostValidation: 'is_granted("' . DowntimeActionEnum::Cancel->value . '", object)',
            securityPostValidationMessage: 'You are not allowed to cancel this downtime',
        ),
    ],
)]
final class DowntimeResource
{
    /** Why a caller holding the rights of an operation may still be refused it. */
    public const REALTIME_API_NOTE = 'With an API token, the contact also needs the "Reach API Realtime" right.';

    // At most 18 digits, so that every id the route takes fits in an int: a longer one is not found.
    public const ID_REQUIREMENT = '[1-9]\d{0,17}';

    /**
     * @param 'host'|'service' $resourceType
     * @param string|null $comment as stored: render it as plain text, never as HTML
     * @param \DateTimeImmutable|null $entryTime left out, as the start and end times, when the broker stored none
     * @param int $duration in seconds: for a fixed downtime the length of its window, for a flexible one how long it
     *                      runs once started
     * @param bool $fixed whether it lasts its whole window, rather than its duration from when the resource fails
     * @param 'scheduled'|'in_progress'|'finished'|'cancelled' $status
     * @param bool $isRecurrent whether a recurrent downtime scheduled it
     * @param bool $isCancellable whether it may be cancelled: it is scheduled or in progress, its poller still exists
     *                            and its engine gave it an id. The user's rights are not taken into account.
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $resourceType,
        public DowntimeHostOutput $host,
        public ?DowntimeServiceOutput $service,
        public ?string $author,
        public ?string $comment,
        public ?\DateTimeImmutable $entryTime,
        public ?\DateTimeImmutable $startTime,
        public ?\DateTimeImmutable $endTime,
        public ?\DateTimeImmutable $actualStartTime,
        public ?\DateTimeImmutable $actualEndTime,
        public int $duration,
        public bool $fixed,
        public string $status,
        public bool $isRecurrent,
        public bool $isCancellable,
    ) {
    }
}
