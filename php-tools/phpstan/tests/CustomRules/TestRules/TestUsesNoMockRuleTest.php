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
use Tools\PhpStan\CustomRules\TestRules\TestUsesNoMockRule;

/**
 * @extends RuleTestCase<TestUsesNoMockRule>
 */
final class TestUsesNoMockRuleTest extends RuleTestCase
{
    public function testReportsPhpUnitAndMockeryDoublesInTestCases(): void
    {
        $this->analyse([__DIR__ . '/Fixture/mocks.php.inc'], [
            [$this->message('createMock'), 16],
            [$this->message('createStub'), 17],
            [$this->message('getMockBuilder'), 18],
            [$this->message('Mockery::mock'), 19],
            [$this->message('Mockery::spy'), 20],
        ]);
    }

    protected function getRule(): Rule
    {
        return new TestUsesNoMockRule();
    }

    private function message(string $method): string
    {
        return \sprintf(
            'Replace %s() with a hand-written fake in a Double/ folder. A mock is allowed only when no fake can replace the dependency.',
            $method,
        );
    }
}
