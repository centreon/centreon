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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceChoiceTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceTemplatePairChoiceTransformer;
use PHPUnit\Framework\TestCase;

final class ServiceGroupSelectorRowTransformersTest extends TestCase
{
    public function testAServiceRowBecomesAChoiceWithItsRawNames(): void
    {
        $choice = (new ServiceChoiceTransformer())->transform(
            ['host_id' => '12', 'host_name' => 'srv web 01', 'service_id' => '340', 'service_description' => ' HTTP'],
        );

        self::assertSame([340, ' HTTP', 12, 'srv web 01'], [$choice->id->value, $choice->name, $choice->hostId->value, $choice->hostName]);
    }

    public function testATemplatePairRowBecomesAChoiceWithItsRawNames(): void
    {
        $choice = (new ServiceTemplatePairChoiceTransformer())->transform(
            ['host_id' => '3', 'host_name' => 'generic host', 'service_id' => '10', 'service_description' => 'generic-active-service'],
        );

        self::assertSame(
            [3, 'generic host', 10, 'generic-active-service'],
            [$choice->hostTemplateId->value, $choice->hostTemplateName, $choice->serviceTemplateId->value, $choice->serviceTemplateName],
        );
    }
}
