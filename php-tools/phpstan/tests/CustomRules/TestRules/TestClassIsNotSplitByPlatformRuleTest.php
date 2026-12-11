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
use Tools\PhpStan\CustomRules\TestRules\TestClassIsNotSplitByPlatformRule;

/**
 * @extends RuleTestCase<TestClassIsNotSplitByPlatformRule>
 */
final class TestClassIsNotSplitByPlatformRuleTest extends RuleTestCase
{
    public function testReportsTestClassesSuffixedByPlatform(): void
    {
        $this->analyse([__DIR__ . '/Fixture/platform_split.php.inc'], [
            [
                "The test class CreateHostCommandHandlerCloudTest must not be split by platform: test the Cloud and on-premise cases in the block's own test file.",
                9,
            ],
            [
                "The test class CreateHostCommandHandlerOnPremTest must not be split by platform: test the Cloud and on-premise cases in the block's own test file.",
                13,
            ],
        ]);
    }

    protected function getRule(): Rule
    {
        return new TestClassIsNotSplitByPlatformRule();
    }
}
