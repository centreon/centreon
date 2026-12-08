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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Model\ServiceChoice;
use App\MonitoringConfiguration\Domain\Model\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Service\ServiceChoicesTransformer;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceTemplate\ServiceTemplatePairChoicesTransformer;
use PHPUnit\Framework\TestCase;

final class ServiceGroupSelectorTransformersTest extends TestCase
{
    public function testAServiceChoiceIsLabelledHostSlashService(): void
    {
        $output = (new ServiceChoicesTransformer())->transform(new ServiceChoice(new ServiceId(340), 'HTTP', new HostId(12), 'srv-web-01'));

        self::assertSame(
            [340, 'srv-web-01 / HTTP', 12, 'srv-web-01'],
            [$output->id, $output->name, $output->host->id, $output->host->name],
        );
    }

    public function testATemplatePairChoiceIsLabelledHostTemplateSlashServiceTemplate(): void
    {
        $output = (new ServiceTemplatePairChoicesTransformer())->transform(
            new ServiceTemplatePairChoice(new HostTemplateId(3), 'generic-host', new ServiceTemplateId(10), 'generic-active-service'),
        );

        self::assertSame(
            ['generic-host / generic-active-service', 3, 'generic-host', 10, 'generic-active-service'],
            [$output->name, $output->hostTemplate->id, $output->hostTemplate->name, $output->serviceTemplate->id, $output->serviceTemplate->name],
        );
    }
}
