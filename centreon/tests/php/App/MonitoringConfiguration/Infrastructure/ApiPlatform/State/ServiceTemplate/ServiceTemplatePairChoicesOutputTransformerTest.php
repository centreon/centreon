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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceTemplate;

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceTemplate\ServiceTemplatePairChoicesOutputTransformer;
use PHPUnit\Framework\TestCase;

final class ServiceTemplatePairChoicesOutputTransformerTest extends TestCase
{
    public function testATemplatePairChoiceIsLabelledHostTemplateSlashServiceTemplate(): void
    {
        $output = (new ServiceTemplatePairChoicesOutputTransformer())->transform(
            new ServiceTemplatePairChoice(new HostTemplateId(3), 'generic-host', new ServiceTemplateId(10), 'generic-active-service'),
        );

        self::assertSame(
            ['generic-host / generic-active-service', 3, 'generic-host', 10, 'generic-active-service'],
            [$output->name, $output->hostTemplate->id, $output->hostTemplate->name, $output->serviceTemplate->id, $output->serviceTemplate->name],
        );
    }
}
