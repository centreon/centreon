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

namespace Tools\PhpStan\CustomRules\RepositoryRules;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NullType;

/**
 * Reports a public repository method whose name hides its contract: a get* whose return type is nullable,
 * whatever it returns (find* is the nullable form), and a fetch named with another verb.
 *
 * @implements Rule<ClassMethod>
 */
final readonly class RepositoryFetchNamingRule implements Rule
{
    private const string REPOSITORY_PATTERN = '/Repository(Interface)?$/';
    private const string OTHER_FETCH_VERBS = '/^(load|fetch|retrieve|resolve)[A-Z]/';

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /**
     * @param ClassMethod $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $scope->getClassReflection();
        if (! $class instanceof ClassReflection || ! $node->isPublic() || preg_match(self::REPOSITORY_PATTERN, $class->getName()) !== 1) {
            return [];
        }

        $method = $node->name->toString();
        if (preg_match(self::OTHER_FETCH_VERBS, $method) === 1) {
            return [$this->error(\sprintf('The repository method %s::%s() fetches with another verb: name it find* (may be missing) or get* (must exist).', $class->getName(), $method))];
        }

        if (preg_match('/^get[A-Z]/', $method) !== 1) {
            return [];
        }

        $returnType = $class->getNativeMethod($method)->getVariants()[0]->getReturnType();
        if (! $returnType->accepts(new NullType(), true)->yes()) {
            return [];
        }

        return [$this->error(\sprintf('The repository method %s::%s() may return null: name it find*, or make it throw a not-found exception.', $class->getName(), $method))];
    }

    private function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('repository.fetchName')->build();
    }
}
