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
use Tools\PhpStan\CustomRules\ArchitectureRules\LoggerOnlyInInfrastructureRule;

/**
 * @extends RuleTestCase<LoggerOnlyInInfrastructureRule>
 */
final class LoggerOnlyInInfrastructureRuleTest extends RuleTestCase
{
    public function testReportsLoggersInApplicationDomainAndRepositoriesOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixture/logger_layers.php.inc'], [
            [$this->message('App\Host\Application\Command\CreateHostCommandHandler'), 7],
            [$this->message('App\Host\Infrastructure\Dbal\DbalHostRepository'), 20],
        ]);
    }

    protected function getRule(): Rule
    {
        return new LoggerOnlyInInfrastructureRule([
            '#^App\\\\[^\\\\]+\\\\(Application|Domain)\\\\#',
            '#^App\\\\.+Repository$#',
        ]);
    }

    private function message(string $className): string
    {
        return \sprintf(
            'The class %s must not depend on a logger: log from the Infrastructure layer, and let a repository failure propagate.',
            $className,
        );
    }
}
