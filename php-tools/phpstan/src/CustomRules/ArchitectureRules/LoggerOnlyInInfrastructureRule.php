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

namespace Tools\PhpStan\CustomRules\ArchitectureRules;

use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a class matching one of the configured patterns (Application, Domain, repositories)
 * that depends on PSR-3 logging: a failure is logged once, by the Infrastructure.
 *
 * @implements Rule<Class_>
 */
final readonly class LoggerOnlyInInfrastructureRule implements Rule
{
    private const string LOG_NAMESPACE = 'Psr\Log\\';

    /**
     * @param list<string> $classPatterns regular expressions matched against the class name
     */
    public function __construct(
        private array $classPatterns = [],
    ) {
    }

    public function getNodeType(): string
    {
        return Class_::class;
    }

    /**
     * @param Class_ $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        $className = $node->namespacedName->toString();

        if (! $this->isTargeted($className) || ! $this->usesLogging($node)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The class %s must not depend on a logger: log from the Infrastructure layer, and let a repository failure propagate.',
                $className,
            ))
                ->identifier('logger.layer')
                ->build(),
        ];
    }

    private function isTargeted(string $className): bool
    {
        foreach ($this->classPatterns as $pattern) {
            if (preg_match($pattern, $className) === 1) {
                return true;
            }
        }

        return false;
    }

    private function usesLogging(Class_ $node): bool
    {
        $found = (new NodeFinder())->findFirst(
            $node->stmts,
            static fn (Node $child): bool => $child instanceof FullyQualified
                && str_starts_with($child->toString(), self::LOG_NAMESPACE),
        );

        return $found instanceof Node;
    }
}
