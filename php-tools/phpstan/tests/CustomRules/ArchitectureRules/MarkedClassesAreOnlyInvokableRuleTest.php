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
use Tools\PhpStan\CustomRules\ArchitectureRules\MarkedClassesAreOnlyInvokableRule;

/**
 * @extends RuleTestCase<MarkedClassesAreOnlyInvokableRule>
 */
final class MarkedClassesAreOnlyInvokableRuleTest extends RuleTestCase
{
    public function testReportsMarkedClassesWithoutInvokeOrWithExtraPublicMethods(): void
    {
        $this->analyse([__DIR__ . '/Fixture/invokable_handlers.php.inc'], [
            ['The class FixtureApp\Invokable\HandlerWithoutInvoke must have "__invoke" method', 30],
            ['The class FixtureApp\Invokable\HandlerWithExtraMethod has public methods other than "__construct" and "__invoke"', 38],
            ['The class FixtureApp\Invokable\TraitResetHandler has public methods other than "__construct" and "__invoke"', 78],
            ['The class FixtureApp\Invokable\KelvinSignInvokedHandler has public methods other than "__construct" and "__invoke"', 101],
        ]);
    }

    protected function getRule(): Rule
    {
        return new MarkedClassesAreOnlyInvokableRule($this->createReflectionProvider(), [\FixtureApp\Invokable\AsHandler::class]);
    }
}
