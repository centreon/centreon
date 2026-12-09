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

namespace Tests\App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class ServiceTemplatePairChoiceCriteriaTest extends TestCase
{
    public function testWithHostTemplateOrServiceTemplateNameRejectsAnEmptyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ServiceTemplatePairChoiceCriteria::unscoped()->withHostTemplateOrServiceTemplateName('');
    }

    public function testWithHostTemplateOrServiceTemplateNameReturnsACopy(): void
    {
        $criteria = ServiceTemplatePairChoiceCriteria::unscoped();

        $filtered = $criteria->withHostTemplateOrServiceTemplateName('0');

        self::assertNotSame($criteria, $filtered);
        self::assertNull($criteria->getHostTemplateOrServiceTemplateName());
        self::assertSame('0', $filtered->getHostTemplateOrServiceTemplateName());
    }

    public function testWithPairsReturnsACopy(): void
    {
        $criteria = ServiceTemplatePairChoiceCriteria::unscoped();
        $pairs = new Collection([new ServiceTemplatePair(new HostTemplateId(3), new ServiceTemplateId(30))], ServiceTemplatePair::class);

        $filtered = $criteria->withPairs($pairs);

        self::assertNull($criteria->getPairs());
        self::assertSame($pairs, $filtered->getPairs());
    }
}
