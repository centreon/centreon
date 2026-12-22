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
 * Reports a pure enum under the configured namespace: an enum is backed by its business value, so the
 * serializer and API Platform read and write it without a hand-written resolver.
 *
 * @implements Rule<InClassNode>
 */
final readonly class EnumIsBackedRule implements Rule
{
    public function __construct(private string $namespacePrefix)
    {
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
        if (! $class->isEnum() || $class->isBackedEnum() || ! str_starts_with($class->getName(), $this->namespacePrefix)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The enum %s must be backed by its business value: a string by default, an int for a numeric business value.',
                $class->getName(),
            ))
                ->identifier('enum.backed')
                ->build(),
        ];
    }
}
