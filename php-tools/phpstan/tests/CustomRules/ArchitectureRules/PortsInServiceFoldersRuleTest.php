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

namespace Tools\PhpStan\Tests\CustomRules\ArchitectureRules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\ArchitectureRules\PortsInServiceFoldersRule;

/**
 * @extends RuleTestCase<PortsInServiceFoldersRule>
 */
final class PortsInServiceFoldersRuleTest extends RuleTestCase
{
    public function testReportsPortsInTheWrongServiceFolder(): void
    {
        $this->analyse([__DIR__ . '/Fixture/service_ports.php.inc'], [
            ['The port FixtureApp\Ports\Domain\Service\Synchronizer takes or returns no Domain type: a technical port lives in the Application layer.', 26],
            ['The interface FixtureApp\Ports\Application\Service\Locker is in an Application service folder: a port whose signatures use a Domain type goes in Domain/Service, a technical port next to the handlers that call it.', 41],
        ]);
    }

    protected function getRule(): Rule
    {
        return new PortsInServiceFoldersRule(
            '#^FixtureApp\\\\[^\\\\]+\\\\Domain\\\\Service\\\\#',
            '#^FixtureApp\\\\[^\\\\]+\\\\Application\\\\Service\\\\#',
            '#^FixtureApp\\\\[^\\\\]+\\\\Domain\\\\#',
        );
    }
}
