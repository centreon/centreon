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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActivityLog;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\ResolvedTarget;
use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\ActivityLogRepository;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use App\ActivityLogging\Domain\Repository\ServiceParentRepository;
use App\ActivityLogging\Domain\Service\ServiceParentResolver;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogActorOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogResource;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetOutput;
use App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog\ActivityLogTargetParentOutput;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactId;
use App\MonitoringConfiguration\Domain\Aggregate\NotificationContact\NotificationContactName;
use App\MonitoringConfiguration\Domain\Repository\HostGroupRepository;
use App\MonitoringConfiguration\Domain\Repository\HostRepository;
use App\MonitoringConfiguration\Domain\Repository\NotificationContactRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use App\Shared\Infrastructure\ApiPlatform\State\PaginationResolver;
use App\Shared\Infrastructure\ApiPlatform\State\SortAwareProviderTrait;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProviderInterface<ActivityLogResource>
 */
final readonly class ListActivityLogsProvider implements ProviderInterface
{
    use FilterAwareProviderTrait;
    use SortAwareProviderTrait;

    /**
     * Every type a log can be read as; a host template is logged as a host and cannot be told apart.
     */
    public const FILTERABLE_TARGET_TYPES = [
        'Command', 'TimePeriod', 'Contact', 'ContactGroup', 'Host', 'HostGroup', 'Service', 'ServiceGroup', 'Trap',
        'TrapGroup', 'Escalation', 'HostDependency', 'HostGroupDependency', 'ServiceDependency', 'ServiceGroupDependency',
        'MetaServiceDependency', 'Poller', 'Engine', 'Broker', 'Resource', 'MetaService', 'AccessGroup', 'MenuAccess',
        'ResourceAccess', 'ActionAccess', 'Manufacturer', 'HostCategory', 'ServiceCategory', 'HostSeverity', 'ServiceSeverity',
    ];

    /**
     * Every action a log is shown with; a mass change is shown, and filtered, as an update.
     */
    public const FILTERABLE_ACTIONS = ['Add', 'Update', 'Delete', 'Enable', 'Disable'];
    private const DATE_TIME_PATTERN = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?)(?:\.\d+)?(Z|[+-](?:0\d|1[0-3]):?[0-5]\d|[+-]14:?00)?$/';

    /**
     * @param TransformerInterface<ActivityLog, ActivityLogResource> $transformer
     */
    public function __construct(
        #[Autowire(service: ActivityLogResourceTransformer::class)]
        private TransformerInterface $transformer,
        private ActivityLogRepository $repository,
        private ServiceParentRepository $serviceParentRepository,
        private HostRepository $hostRepository,
        private HostGroupRepository $hostGroupRepository,
        private NotificationContactRepository $contactRepository,
        private ServiceParentResolver $serviceParentResolver,
        private PaginationResolver $paginationResolver,
    ) {
    }

    /**
     * @return iterable<ActivityLogResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $criteria = ActivityLogCriteria::unscoped();
        $pagination = $this->paginationResolver->resolve($operation, $context);
        if ($pagination instanceof Pagination) {
            $criteria = $criteria->withPagination($pagination);
        }

        /** @var array<string, mixed> $filters */
        $filters = $context['filters'] ?? [];
        $criteria = $this->applyFilters($filters, $criteria);
        $criteria = $this->handleSort($filters, $criteria);

        $resources = $this->transformLogs(array_values($this->repository->findAll($criteria)->toArray()));

        if (! $pagination instanceof Pagination) {
            return $resources;
        }

        return new ActivityLogPartialPaginator($resources, $pagination->page, $pagination->itemsPerPage);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(array $filters, ActivityLogCriteria $criteria): ActivityLogCriteria
    {
        if (($name = $this->handleLikeFilter($filters['object_name'] ?? null, 'object_name')) !== null) {
            $criteria = $criteria->withName($name);
        }

        $actorIds = array_map(
            fn (string $value): ActorId => new ActorId((int) $this->handlePositiveIntFilter($value, 'actor_id')),
            $this->listFilter($filters['actor_id'] ?? null, 'The "actor_id" filter must be a positive integer.'),
        );
        if ($actorIds !== []) {
            $criteria = $criteria->withActorIds(...$actorIds);
        }

        $typeMessage = sprintf('The "target_type" filter must be one of "%s".', implode('", "', self::FILTERABLE_TARGET_TYPES));
        $targetTypes = array_map(
            static fn (string $value): TargetTypeEnum => in_array($value, self::FILTERABLE_TARGET_TYPES, true)
                ? TargetTypeEnum::from($value)
                : throw new BadRequestHttpException($typeMessage),
            $this->listFilter($filters['target_type'] ?? null, $typeMessage),
        );
        if ($targetTypes !== []) {
            $criteria = $criteria->withTargetTypes(...$targetTypes);
        }

        if (($targetIdValue = $this->handlePositiveIntFilter($filters['target_id'] ?? null, 'target_id')) !== null) {
            $criteria = $criteria->withTargetId(new TargetId($targetIdValue));
        }

        $actionMessage = sprintf('The "action" filter must be one of "%s".', implode('", "', self::FILTERABLE_ACTIONS));
        $actions = [];
        foreach ($this->listFilter($filters['action'] ?? null, $actionMessage) as $value) {
            if (! in_array($value, self::FILTERABLE_ACTIONS, true)) {
                throw new BadRequestHttpException($actionMessage);
            }
            $actions[] = ActionEnum::from($value);
            // a mass change is shown as an update, so filtering on updates also finds the mass changes
            if ($value === ActionEnum::Update->value) {
                $actions[] = ActionEnum::MassChange;
            }
        }
        if ($actions !== []) {
            $criteria = $criteria->withActions(...$actions);
        }

        return $this->applyDateFilter($filters['date'] ?? null, $criteria);
    }

    /**
     * The non-empty values of a filter sent as "x=v" or repeated as "x[]=v".
     *
     * @return list<string>
     */
    private function listFilter(mixed $value, string $invalidMessage): array
    {
        if ($value === null) {
            return [];
        }

        $values = [];
        foreach (is_array($value) ? $value : [$value] as $item) {
            if (! is_string($item)) {
                throw new BadRequestHttpException($invalidMessage);
            }
            if ($item !== '') {
                $values[] = $item;
            }
        }

        return $values;
    }

    private function applyDateFilter(mixed $date, ActivityLogCriteria $criteria): ActivityLogCriteria
    {
        if ($date === null) {
            return $criteria;
        }
        if (! is_array($date)) {
            throw new BadRequestHttpException('The "date" filter must use the "date[from]=value" or "date[to]=value" format.');
        }

        if (($date['from'] ?? '') !== '') {
            $criteria = $criteria->withDateFrom($this->parseDateTime($date['from'], 'date[from]'));
        }
        if (($date['to'] ?? '') !== '') {
            return $criteria->withDateTo($this->parseDateTime($date['to'], 'date[to]'));
        }

        return $criteria;
    }

    /**
     * An ISO 8601 date-time down to the minute, its fraction of a second dropped; without an offset it is
     * read in the server time zone.
     */
    private function parseDateTime(mixed $value, string $filterName): \DateTimeImmutable
    {
        $invalid = new BadRequestHttpException(sprintf('The "%s" filter must be an ISO 8601 date-time.', $filterName));
        if (! is_string($value) || preg_match(self::DATE_TIME_PATTERN, $value, $matches) !== 1) {
            throw $invalid;
        }

        $dateTime = mb_strlen($matches[1]) === 16 ? $matches[1] . ':00' : $matches[1];
        $offset = $matches[2] ?? '';
        $timeZone = $offset === '' ? new \DateTimeZone(date_default_timezone_get()) : new \DateTimeZone($offset === 'Z' ? 'UTC' : $offset);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $dateTime, $timeZone);
        if ($parsed === false || $parsed->format('Y-m-d\TH:i:s') !== $dateTime) {
            throw $invalid;
        }

        return $parsed;
    }

    /**
     * @param list<ActivityLog> $logs
     *
     * @return list<ActivityLogResource>
     */
    private function transformLogs(array $logs): array
    {
        $serviceIds = [];
        $actorIds = [];
        foreach ($logs as $log) {
            if ($log->target->type === TargetTypeEnum::Service) {
                $serviceIds[$log->target->id->value] = $log->target->id;
            }
            if ($log->actor !== null) {
                $actorIds[$log->actor->id->value] = new NotificationContactId($log->actor->id->value);
            }
        }

        /** @var array<int, ServiceParent> $parents */
        $parents = $serviceIds === []
            ? []
            : $this->serviceParentRepository->findLatestParents(new Collection(array_values($serviceIds), TargetId::class))->toArray();
        [$hostNames, $hostGroupNames] = $this->findParentNames($parents);
        /** @var array<int, NotificationContactName> $actorNames */
        $actorNames = $actorIds === []
            ? []
            : $this->contactRepository->findNamesByIds(new Collection(array_values($actorIds), NotificationContactId::class))->toArray();

        $resources = [];
        foreach ($logs as $log) {
            $resource = $this->transformer->transform($log);
            $resolved = $this->serviceParentResolver->resolve($log->target, $parents[$log->target->id->value] ?? null, $hostNames, $hostGroupNames);
            $resource->target = new ActivityLogTargetOutput(
                $log->target->id->value,
                $log->target->type,
                $resolved->name->value,
                $this->parentOutput($resolved),
            );
            if ($resource->actor instanceof ActivityLogActorOutput) {
                $resource->actor = new ActivityLogActorOutput($resource->actor->id, $actorNames[$resource->actor->id]->value ?? null);
            }
            $resources[] = $resource;
        }

        return $resources;
    }

    /**
     * The current name of each parent, else the name it was last logged with.
     *
     * @param array<int, ServiceParent> $parents
     *
     * @return array{array<int, string>, array<int, string>} host names and host group names, by id
     */
    private function findParentNames(array $parents): array
    {
        $hostIds = [];
        $hostGroupIds = [];
        foreach ($parents as $parent) {
            foreach ($parent->ids as $id) {
                if ($parent->type === ServiceParentTypeEnum::Host) {
                    $hostIds[$id] = new HostId($id);
                } else {
                    $hostGroupIds[$id] = new HostGroupId($id);
                }
            }
        }

        $hostNames = [];
        if ($hostIds !== []) {
            /** @var HostName $name */
            foreach ($this->hostRepository->findNamesByIds(new Collection(array_values($hostIds), HostId::class)) as $id => $name) {
                $hostNames[$id] = $name->value;
            }
            $missingHostIds = array_values(array_diff_key($hostIds, $hostNames));
            if ($missingHostIds !== []) {
                /** @var TargetName $name */
                foreach ($this->serviceParentRepository->findStoredHostNames(new Collection($missingHostIds, HostId::class)) as $id => $name) {
                    $hostNames[$id] = $name->value;
                }
            }
        }

        $hostGroupNames = [];
        if ($hostGroupIds !== []) {
            /** @var HostGroupName $name */
            foreach ($this->hostGroupRepository->findNamesByIds(new Collection(array_values($hostGroupIds), HostGroupId::class)) as $id => $name) {
                $hostGroupNames[$id] = $name->value;
            }
            $missingHostGroupIds = array_values(array_diff_key($hostGroupIds, $hostGroupNames));
            if ($missingHostGroupIds !== []) {
                /** @var TargetName $name */
                foreach ($this->serviceParentRepository->findStoredHostGroupNames(new Collection($missingHostGroupIds, HostGroupId::class)) as $id => $name) {
                    $hostGroupNames[$id] = $name->value;
                }
            }
        }

        return [$hostNames, $hostGroupNames];
    }

    private function parentOutput(ResolvedTarget $resolved): ?ActivityLogTargetParentOutput
    {
        return $resolved->parentType instanceof ServiceParentTypeEnum
            ? new ActivityLogTargetParentOutput($resolved->parentType, $resolved->parentNames)
            : null;
    }
}
