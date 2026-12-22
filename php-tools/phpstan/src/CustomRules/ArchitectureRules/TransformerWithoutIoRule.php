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
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Reports a transformer whose constructor injects something that performs I/O: a type listed in
 * forbiddenTypes (or a subtype), or a type whose namespace, or that of one of its parents or interfaces,
 * contains one of forbiddenNamespaces.
 * What a mapping needs is fetched before it and passed as input.
 *
 * @implements Rule<InClassNode>
 */
final readonly class TransformerWithoutIoRule implements Rule
{
    /**
     * @param class-string $transformerInterface
     * @param list<class-string> $forbiddenTypes
     * @param list<string> $forbiddenNamespaces
     */
    public function __construct(
        private string $transformerInterface,
        private array $forbiddenTypes,
        private array $forbiddenNamespaces,
    ) {
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @param InClassNode $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        if (! $class->isClass() || ! $class->implementsInterface($this->transformerInterface) || ! $class->hasConstructor()) {
            return [];
        }

        $errors = [];
        foreach ($class->getConstructor()->getOnlyVariant()->getParameters() as $parameter) {
            foreach ($parameter->getType()->getObjectClassNames() as $dependency) {
                if (! $this->performsIo($dependency)) {
                    continue;
                }
                $errors[] = RuleErrorBuilder::message(\sprintf(
                    'The transformer %s injects %s: a transformer does no I/O, fetch what it maps before calling it.',
                    $class->getName(),
                    $dependency,
                ))
                    ->identifier('transformer.io')
                    ->build();
            }
        }

        return $errors;
    }

    private function performsIo(string $dependency): bool
    {
        $dependencyType = new ObjectType($dependency);
        $reflection = $dependencyType->getClassReflection();
        $names = [$dependency];
        if ($reflection instanceof ClassReflection) {
            foreach ([...$reflection->getParents(), ...$reflection->getInterfaces()] as $ancestor) {
                $names[] = $ancestor->getName();
            }
        }
        foreach ($this->forbiddenNamespaces as $namespace) {
            foreach ($names as $name) {
                if (str_contains('\\' . $name, $namespace)) {
                    return true;
                }
            }
        }
        foreach ($this->forbiddenTypes as $forbidden) {
            if ((new ObjectType($forbidden))->isSuperTypeOf($dependencyType)->yes()) {
                return true;
            }
        }

        return false;
    }
}
