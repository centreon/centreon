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

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\MiscRules\NoErrorSuppressionRule;

/**
 * @extends RuleTestCase<NoErrorSuppressionRule>
 */
final class NoErrorSuppressionRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'Do not silence an error with the @ operator: check the precondition, test the result and throw, or use an API that throws.';

    public function testReportsTheOperatorExceptOnADeprecationNotice(): void
    {
        $this->analyse([__DIR__ . '/Fixture/error_suppression.php.inc'], [
            [self::MESSAGE, 9],
            [self::MESSAGE, 12],
            [self::MESSAGE, 13],
            [self::MESSAGE, 14],
        ]);
    }

    protected function getRule(): Rule
    {
        return new NoErrorSuppressionRule();
    }
}
