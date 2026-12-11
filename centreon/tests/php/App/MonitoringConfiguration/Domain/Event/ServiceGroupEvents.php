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

namespace Tests\App\MonitoringConfiguration\Domain\Event;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupCreated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDeleted;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDisabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupDuplicated;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupEnabled;
use App\MonitoringConfiguration\Domain\Event\ServiceGroupUpdated;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

/**
 * Builds the service group events the side-effect handlers consume.
 */
final class ServiceGroupEvents
{
    /**
     * @param list<int> $ruleIds
     * @param list<int> $pollerIds
     */
    public static function created(
        int $id = 12,
        ?ActingUser $actor = null,
        array $ruleIds = [],
        array $pollerIds = [],
    ): ServiceGroupCreated {
        return new ServiceGroupCreated(
            id: new ServiceGroupId($id),
            name: new ServiceGroupName('web_sg'),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: new GeoCoordinates('48.85', '2.35'),
            comment: new ServiceGroupComment('Front'),
            activated: true,
            services: new Collection([
                new HostServicePair(new HostId(3), new ServiceId(10)),
                new HostServicePair(new HostId(4), new ServiceId(11)),
            ], HostServicePair::class),
            serviceTemplates: new Collection([new ServiceTemplatePair(new HostTemplateId(5), new ServiceTemplateId(50))], ServiceTemplatePair::class),
            resourceAccessRuleIds: new Collection(array_map(static fn (int $ruleId): AccessGroupId => new AccessGroupId($ruleId), $ruleIds), AccessGroupId::class),
            pollerIds: new Collection(array_map(static fn (int $pollerId): PollerId => new PollerId($pollerId), $pollerIds), PollerId::class),
            actor: $actor ?? TestActingUsers::restricted(7),
            firedAt: new \DateTimeImmutable('2026-12-09 10:00:00'),
        );
    }

    /**
     * @param list<int> $ruleIds
     * @param ?list<int> $newRuleIds
     * @param list<int> $previousPollerIds
     * @param list<int> $pollerIds
     */
    public static function updated(
        int $id = 12,
        ?ActingUser $actor = null,
        array $ruleIds = [],
        ?array $newRuleIds = null,
        array $previousPollerIds = [],
        array $pollerIds = [],
    ): ServiceGroupUpdated {
        $created = self::created($id);

        return new ServiceGroupUpdated(
            id: $created->id,
            name: new ServiceGroupName('db_sg'),
            alias: null,
            geoCoordinates: null,
            comment: null,
            activated: false,
            services: $created->services,
            serviceTemplates: $created->serviceTemplates,
            resourceAccessRuleIds: self::ruleIds($ruleIds),
            newResourceAccessRuleIds: $newRuleIds === null ? null : self::ruleIds($newRuleIds),
            previousPollerIds: self::pollerIds($previousPollerIds),
            pollerIds: self::pollerIds($pollerIds),
            actor: $actor ?? TestActingUsers::restricted(7),
            firedAt: new \DateTimeImmutable('2026-12-09 11:00:00'),
        );
    }

    /**
     * @param list<int> $pollerIds
     */
    public static function enabled(int $id = 12, ?ActingUser $actor = null, array $pollerIds = []): ServiceGroupEnabled
    {
        return new ServiceGroupEnabled(
            new ServiceGroupId($id),
            new ServiceGroupName('web_sg'),
            self::pollerIds($pollerIds),
            $actor ?? TestActingUsers::restricted(7),
            new \DateTimeImmutable('2026-12-09 12:00:00'),
        );
    }

    /**
     * @param list<int> $pollerIds
     */
    public static function disabled(int $id = 12, ?ActingUser $actor = null, array $pollerIds = []): ServiceGroupDisabled
    {
        return new ServiceGroupDisabled(
            new ServiceGroupId($id),
            new ServiceGroupName('web_sg'),
            self::pollerIds($pollerIds),
            $actor ?? TestActingUsers::restricted(7),
            new \DateTimeImmutable('2026-12-09 13:00:00'),
        );
    }

    /**
     * @param list<int> $previousPollerIds
     */
    public static function deleted(int $id = 12, ?ActingUser $actor = null, array $previousPollerIds = []): ServiceGroupDeleted
    {
        return new ServiceGroupDeleted(
            new ServiceGroupId($id),
            new ServiceGroupName('web_sg'),
            self::pollerIds($previousPollerIds),
            $actor ?? TestActingUsers::restricted(7),
            new \DateTimeImmutable('2026-12-09 14:00:00'),
        );
    }

    /**
     * @param list<int> $ruleIds
     * @param list<int> $pollerIds
     */
    public static function duplicated(
        int $id = 13,
        int $sourceId = 12,
        ?ActingUser $actor = null,
        array $ruleIds = [],
        array $pollerIds = [],
    ): ServiceGroupDuplicated {
        $created = self::created($sourceId);

        return new ServiceGroupDuplicated(
            id: new ServiceGroupId($id),
            name: new ServiceGroupName('web_sg_1'),
            sourceId: new ServiceGroupId($sourceId),
            alias: $created->alias,
            geoCoordinates: $created->geoCoordinates,
            comment: $created->comment,
            activated: $created->activated,
            services: $created->services,
            serviceTemplates: $created->serviceTemplates,
            resourceAccessRuleIds: self::ruleIds($ruleIds),
            pollerIds: self::pollerIds($pollerIds),
            actor: $actor ?? TestActingUsers::restricted(7),
            firedAt: new \DateTimeImmutable('2026-12-09 15:00:00'),
        );
    }

    /**
     * @param list<int> $ruleIds
     *
     * @return Collection<AccessGroupId>
     */
    private static function ruleIds(array $ruleIds): Collection
    {
        return new Collection(array_map(static fn (int $ruleId): AccessGroupId => new AccessGroupId($ruleId), $ruleIds), AccessGroupId::class);
    }

    /**
     * @param list<int> $pollerIds
     *
     * @return Collection<PollerId>
     */
    private static function pollerIds(array $pollerIds): Collection
    {
        return new Collection(array_map(static fn (int $pollerId): PollerId => new PollerId($pollerId), $pollerIds), PollerId::class);
    }
}
