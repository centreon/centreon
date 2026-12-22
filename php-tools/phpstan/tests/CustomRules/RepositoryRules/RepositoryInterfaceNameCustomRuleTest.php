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

namespace Tools\PhpStan\Tests\CustomRules\RepositoryRules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\RepositoryRules\RepositoryInterfaceNameCustomRule;

/**
 * @extends RuleTestCase<RepositoryInterfaceNameCustomRule>
 */
final class RepositoryInterfaceNameCustomRuleTest extends RuleTestCase
{
    public function testReportsRepositoriesWithoutReadOrWriteInterface(): void
    {
        $this->analyse([__DIR__ . '/Fixture/repository_interface_names.php.inc'], [
            ["[CENTREON-RULE]: (RepositoryInterfaceNameCustomRule) At least one Interface name must start with 'Read' or 'Write' and end with 'RepositoryInterface'.", 22],
        ]);
    }

    protected function getRule(): Rule
    {
        return new RepositoryInterfaceNameCustomRule($this->createReflectionProvider());
    }
}
