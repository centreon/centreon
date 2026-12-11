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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\GeoCoordinates;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class ServiceGroupChangeTest extends TestCase
{
    public function testItChangesItsValues(): void
    {
        $group = $this->group();

        $group->rename(new ServiceGroupName('db'));
        $group->changeAlias(new ServiceGroupAlias('Databases'));
        $group->changeGeoCoordinates(GeoCoordinates::fromString(' 48.8566139 , 2.3522219 '));
        $group->changeComment(new ServiceGroupComment('Back'));
        $group->disable();

        self::assertSame(
            ['db', 'Databases', '48.856613,2.352221', 'Back', false],
            [$group->name->value, $group->alias?->value, (string) $group->geoCoordinates, $group->comment?->value, $group->isActivated],
        );

        $group->enable();
        self::assertTrue($group->isActivated);
    }

    public function testItClearsItsCoordinatesAndComment(): void
    {
        $group = $this->group();

        $group->changeGeoCoordinates(null);
        $group->changeComment(null);

        self::assertSame([null, null], [$group->geoCoordinates, $group->comment]);
    }

    public function testItReplacesItsRelationsKeepingEachPairOnceAtItsFirstPosition(): void
    {
        $group = $this->group();

        $group->replaceServices(new Collection([
            new HostServicePair(new HostId(2), new ServiceId(20)),
            new HostServicePair(new HostId(1), new ServiceId(10)),
            new HostServicePair(new HostId(2), new ServiceId(20)),
        ], HostServicePair::class));
        $group->replaceServiceTemplates(new Collection([
            new ServiceTemplatePair(new HostTemplateId(3), new ServiceTemplateId(31)),
            new ServiceTemplatePair(new HostTemplateId(3), new ServiceTemplateId(31)),
        ], ServiceTemplatePair::class));

        self::assertSame(
            [[2, 20], [1, 10]],
            array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $group->services->toArray()),
        );
        self::assertSame(
            [[3, 31]],
            array_map(static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value], $group->serviceTemplates->toArray()),
        );
    }

    private function group(): ServiceGroup
    {
        return new ServiceGroup(
            id: new ServiceGroupId(1),
            name: new ServiceGroupName('web'),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: new GeoCoordinates('45.76', '4.83'),
            comment: new ServiceGroupComment('Front'),
            services: new Collection([new HostServicePair(new HostId(9), new ServiceId(90))], HostServicePair::class),
            serviceTemplates: new Collection([new ServiceTemplatePair(new HostTemplateId(3), new ServiceTemplateId(30))], ServiceTemplatePair::class),
        );
    }
}
