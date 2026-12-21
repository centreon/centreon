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
use Tools\PhpStan\CustomRules\ArchitectureRules\CurrentTimeFromClockRule;

/**
 * @extends RuleTestCase<CurrentTimeFromClockRule>
 */
final class CurrentTimeFromClockRuleTest extends RuleTestCase
{
    public function testReportsCurrentTimeReadsInTargetedNamespacesOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixture/current_time.php.inc'], [
            [$this->message('new DateTimeImmutable()'), 17],
            [$this->message("new DateTimeImmutable('now')"), 18],
            [$this->message("new DateTime('now')"), 19],
            [$this->message('time()'), 20],
            [$this->message('date() without a timestamp'), 21],
        ]);
    }

    protected function getRule(): Rule
    {
        return new CurrentTimeFromClockRule(['#^App\\\\#']);
    }

    private function message(string $call): string
    {
        return \sprintf(
            'Do not read the current time with %s: inject Psr\Clock\ClockInterface, or receive the time as a parameter.',
            $call,
        );
    }
}
