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
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * Reports a non-private method that returns an array, an iterable or a generator of objects, nullable or not,
 * instead of the configured collection, in the classes matching one of the configured patterns. Other objects that
 * can be iterated, such as a paginator, are not checked. Arrays of scalars or enums are values and stay arrays;
 * a method overriding one declared outside those classes keeps the framework signature.
 *
 * @implements Rule<InClassMethodNode>
 */
final readonly class SetOfObjectsIsACollectionRule implements Rule
{
    /**
     * @param list<string> $classPatterns regular expressions matched against the class name
     * @param list<string> $exemptClassPatterns regular expressions matched against the class name
     */
    public function __construct(
        private string $collectionClass,
        private array $classPatterns = [],
        private array $exemptClassPatterns = [],
    ) {
    }

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    /**
     * @param InClassMethodNode $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $method = $node->getMethodReflection();
        $class = $node->getClassReflection();
        if (
            $method->isPrivate()
            || $class->getName() === $this->collectionClass
            || ! $this->matchesAny($this->classPatterns, $class->getName())
            || $this->matchesAny($this->exemptClassPatterns, $class->getName())
            || $this->overridesAForeignMethod($class, $method->getName())
        ) {
            return [];
        }

        $returnType = TypeCombinator::removeNull($method->getVariants()[0]->getReturnType());
        $form = match (true) {
            $returnType->isArray()->yes() => 'an array',
            $returnType->isIterable()->yes() && ! $returnType->isObject()->yes() => 'an iterable',
            (new ObjectType(\Generator::class))->isSuperTypeOf($returnType)->yes() => 'a generator',
            default => null,
        };
        if ($form === null) {
            return [];
        }

        $itemType = $returnType->getIterableValueType();
        if (! $itemType->isObject()->yes() || $itemType->isEnum()->yes()) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The method %s::%s() returns %s of objects: return a %s built with the class of its items.',
                $class->getName(),
                $method->getName(),
                $form,
                $this->collectionClass,
            ))
                ->identifier('collection.return')
                ->build(),
        ];
    }

    private function overridesAForeignMethod(ClassReflection $class, string $methodName): bool
    {
        foreach ([...$class->getParents(), ...$class->getInterfaces()] as $ancestor) {
            if ($ancestor->hasNativeMethod($methodName) && ! $this->matchesAny($this->classPatterns, $ancestor->getName())) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $patterns
     */
    private function matchesAny(array $patterns, string $subject): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $subject) === 1) {
                return true;
            }
        }

        return false;
    }
}
