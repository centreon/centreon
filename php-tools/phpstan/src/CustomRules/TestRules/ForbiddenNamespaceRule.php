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
use PhpParser\Node\Name\FullyQualified;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports any reference to a class of the configured namespaces, such as the legacy
 * global doubles of `tests/php/mock` in code that gets its dependencies injected.
 *
 * @implements Rule<FileNode>
 */
final readonly class ForbiddenNamespaceRule implements Rule
{
    /**
     * @param list<string> $namespaces
     */
    public function __construct(
        private array $namespaces = [],
    ) {
    }

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @param FileNode $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        /** @var list<FullyQualified> $names */
        $names = (new NodeFinder())->findInstanceOf($node->getNodes(), FullyQualified::class);

        foreach ($names as $name) {
            $namespace = $this->forbiddenNamespaceOf($name->toString());

            if ($namespace === null) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(\sprintf('%s must not be used here: the namespace %s is forbidden.', $name->toString(), $namespace))
                ->identifier('namespace.forbidden')
                ->line($name->getStartLine())
                ->build();
        }

        return $errors;
    }

    private function forbiddenNamespaceOf(string $className): ?string
    {
        foreach ($this->namespaces as $namespace) {
            $namespace = mb_rtrim($namespace, '\\');

            if (str_starts_with($className, $namespace . '\\')) {
                return $namespace;
            }
        }

        return null;
    }
}
