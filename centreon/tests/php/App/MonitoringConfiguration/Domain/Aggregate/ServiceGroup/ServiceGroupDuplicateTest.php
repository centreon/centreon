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
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\TestCase;

final class ServiceGroupDuplicateTest extends TestCase
{
    public function testTheCopyHasNoIdTheNewNameAndEveryValueAndRelationOfItsSource(): void
    {
        $source = new ServiceGroup(
            id: new ServiceGroupId(1),
            name: new ServiceGroupName('web'),
            alias: new ServiceGroupAlias('Web'),
            geoCoordinates: new GeoCoordinates('45.76', '4.83'),
            comment: new ServiceGroupComment('Front'),
            isActivated: false,
            services: new Collection([
                new HostServicePair(new HostId(9), new ServiceId(90)),
                new HostServicePair(new HostId(8), new ServiceId(90)),
            ], HostServicePair::class),
            serviceTemplates: new Collection([new ServiceTemplatePair(new HostTemplateId(3), new ServiceTemplateId(30))], ServiceTemplatePair::class),
        );

        $copy = $source->duplicate(new ServiceGroupName('web_1'));

        self::assertNotSame($source, $copy);
        self::assertSame(
            ['web_1', 'Web', '45.76,4.83', 'Front', false],
            [$copy->name->value, $copy->alias?->value, (string) $copy->geoCoordinates, $copy->comment?->value, $copy->isActivated],
        );
        self::assertSame(
            [[9, 90], [8, 90]],
            array_map(static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value], $copy->services->toArray()),
        );
        self::assertSame(
            [[3, 30]],
            array_map(static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value], $copy->serviceTemplates->toArray()),
        );
        self::assertSame('web', $source->name->value);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }
}
