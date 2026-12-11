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

namespace Tools\PhpStan\Tests\CustomRules\TestRules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\TestRules\ForbiddenNamespaceRule;

/**
 * @extends RuleTestCase<ForbiddenNamespaceRule>
 */
final class ForbiddenNamespaceRuleTest extends RuleTestCase
{
    public function testReportsClassesOfAForbiddenNamespaceOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixture/forbidden_namespace.php.inc'], [
            [
                'Centreon\Test\Mock\CentreonDB must not be used here: the namespace Centreon\Test\Mock is forbidden.',
                11,
            ],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ForbiddenNamespaceRule(['Centreon\Test\Mock\\']);
    }
}
