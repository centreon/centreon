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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice;

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceTemplatePairChoiceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEmptyNames(): iterable
    {
        yield 'host template name' => ['', 'generic-active-service'];

        yield 'service template name' => ['generic-host', ''];
    }

    #[DataProvider('provideEmptyNames')]
    public function testItRejectsAnEmptyName(string $hostTemplateName, string $serviceTemplateName): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ServiceTemplatePairChoice(new HostTemplateId(1), $hostTemplateName, new ServiceTemplateId(2), $serviceTemplateName);
    }

    public function testItKeepsTheRawNamesIncludingTheLiteralZero(): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        $choice = new ServiceTemplatePairChoice(new HostTemplateId(1), '0', new ServiceTemplateId(2), ' a template ');

        self::assertSame(['0', ' a template '], [$choice->hostTemplateName, $choice->serviceTemplateName]);
    }
}
