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

namespace Tools\PhpStan\CustomRules\TestRules;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Reports PHPUnit and Mockery test doubles: a test replaces a dependency with a hand-written fake.
 * A mock that no fake can replace (a dependency typed as a concrete class) goes to the baseline.
 *
 * @implements Rule<CallLike>
 */
final readonly class TestUsesNoMockRule implements Rule
{
    private const array PHPUNIT_METHODS = [
        'createconfiguredmock',
        'createconfiguredstub',
        'createmock',
        'createmockforintersectionofinterfaces',
        'createpartialmock',
        'createstub',
        'createstubforintersectionofinterfaces',
        'createtestproxy',
        'getmockbuilder',
        'getmockforabstractclass',
        'getmockfortrait',
    ];
    private const array MOCKERY_METHODS = ['mock', 'namedmock', 'spy'];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @param CallLike $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $method = $this->mockMethod($node, $scope);

        if ($method === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'Replace %s() with a hand-written fake in a Double/ folder. A mock is allowed only when no fake can replace the dependency.',
                $method,
            ))
                ->identifier('test.mock')
                ->build(),
        ];
    }

    private function mockMethod(CallLike $node, Scope $scope): ?string
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
            return null;
        }

        if (! $node->name instanceof Identifier) {
            return null;
        }

        $method = $node->name->toString();
        $lowerMethod = mb_strtolower($method);

        if ($node instanceof StaticCall && $node->class instanceof Name) {
            $class = $scope->resolveName($node->class);

            if ($class === 'Mockery' && \in_array($lowerMethod, self::MOCKERY_METHODS, true)) {
                return 'Mockery::' . $method;
            }
        }

        if (\in_array($lowerMethod, self::PHPUNIT_METHODS, true) && $this->isInTestCase($scope)) {
            return $method;
        }

        return null;
    }

    private function isInTestCase(Scope $scope): bool
    {
        $classReflection = $scope->getClassReflection();

        return $classReflection instanceof ClassReflection && $classReflection->is(TestCase::class);
    }
}
