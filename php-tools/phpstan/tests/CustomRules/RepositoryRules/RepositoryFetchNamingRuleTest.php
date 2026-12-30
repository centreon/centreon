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
use Tools\PhpStan\CustomRules\RepositoryRules\RepositoryFetchNamingRule;

/**
 * @extends RuleTestCase<RepositoryFetchNamingRule>
 */
final class RepositoryFetchNamingRuleTest extends RuleTestCase
{
    public function testReportsNullableGettersAndOtherFetchVerbsOnRepositoriesOnly(): void
    {
        $this->analyse([__DIR__ . '/Fixture/repository_fetch_names.php.inc'], [
            ['The repository method App\Host\Domain\Repository\HostRepository::getByName() may return null: name it find*, or make it throw a not-found exception.', 15],
            ['The repository method App\Host\Domain\Repository\HostRepository::loadAll() fetches with another verb: name it find* (may be missing) or get* (must exist).', 17],
            ['The repository method App\Host\Domain\Repository\HostRepository::resolveTemplate() fetches with another verb: name it find* (may be missing) or get* (must exist).', 19],
        ]);
    }

    protected function getRule(): Rule
    {
        return new RepositoryFetchNamingRule();
    }
}
