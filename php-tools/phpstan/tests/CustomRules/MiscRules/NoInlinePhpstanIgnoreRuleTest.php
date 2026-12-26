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

namespace Tools\PhpStan\Tests\CustomRules\MiscRules;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\MiscRules\NoInlinePhpstanIgnoreRule;

/**
 * @extends RuleTestCase<NoInlinePhpstanIgnoreRule>
 */
final class NoInlinePhpstanIgnoreRuleTest extends RuleTestCase
{
    public function testReportsEverySuppressionCommentButNotStrings(): void
    {
        // The test harness also reports the fixture's comments as unmatched ignores: keep this rule's errors only.
        $errors = array_filter(
            $this->gatherAnalyserErrors([__DIR__ . '/Fixture/inline_ignores.php.inc']),
            static fn (Error $error): bool => $error->getIdentifier() === 'phpstanIgnore.inline',
        );

        self::assertSame([6, 12, 13, 15], array_values(array_map(static fn (Error $error): ?int => $error->getLine(), $errors)));
        foreach ($errors as $error) {
            self::assertFalse($error->canBeIgnored());
        }
    }

    protected function getRule(): Rule
    {
        return new NoInlinePhpstanIgnoreRule();
    }
}
