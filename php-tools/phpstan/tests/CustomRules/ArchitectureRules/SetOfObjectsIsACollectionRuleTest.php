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
use Tools\PhpStan\CustomRules\ArchitectureRules\SetOfObjectsIsACollectionRule;

/**
 * @extends RuleTestCase<SetOfObjectsIsACollectionRule>
 */
final class SetOfObjectsIsACollectionRuleTest extends RuleTestCase
{
    public function testReportsSetsOfObjectsExceptCollectionsEnumsOverridesAndExemptClasses(): void
    {
        $this->analyse([__DIR__ . '/Fixture/set_of_objects.php.inc'], [
            [$this->message('macros', 'an array'), 19],
            [$this->message('legacyMacros', 'an array'), 27],
            [$this->message('nullableMacros', 'an array'), 35],
            [$this->message('iterableMacros', 'an iterable'), 43],
            [$this->message('generatedMacros', 'a generator'), 51],
        ]);
    }

    protected function getRule(): Rule
    {
        return new SetOfObjectsIsACollectionRule(
            \FixtureApp\Shared\Domain\Collection::class,
            ['#^FixtureApp\\\\#'],
            ['#\\\\Infrastructure\\\\ApiPlatform\\\\Resource\\\\#'],
        );
    }

    private function message(string $method, string $form): string
    {
        return \sprintf(
            'The method ' . \FixtureApp\Host\Domain\Host::class . '::%s() returns %s of objects: return a FixtureApp\Shared\Domain\Collection built with the class of its items.',
            $method,
            $form,
        );
    }
}
