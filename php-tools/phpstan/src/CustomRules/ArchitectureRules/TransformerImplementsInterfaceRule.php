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
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a class named XxxTransformer, under the configured namespace, that does not implement the
 * configured transformer interface: every transformer shares its single transform() entry point.
 *
 * @implements Rule<InClassNode>
 */
final readonly class TransformerImplementsInterfaceRule implements Rule
{
    /**
     * @param class-string $transformerInterface
     */
    public function __construct(
        private string $transformerInterface,
        private string $namespacePrefix,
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
        if (
            ! $class->isClass()
            || $class->isAbstract()
            || ! str_ends_with($class->getName(), 'Transformer')
            || ! str_starts_with($class->getName(), $this->namespacePrefix)
            || $class->implementsInterface($this->transformerInterface)
        ) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The transformer %s must implement %s.',
                $class->getName(),
                $this->transformerInterface,
            ))
                ->identifier('transformer.interface')
                ->build(),
        ];
    }
}
