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
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the Cloud and on-premise cases of a block in one test file, so that a case added
 * for one platform cannot be forgotten for the other.
 *
 * @implements Rule<Class_>
 */
final readonly class TestClassIsNotSplitByPlatformRule implements Rule
{
    private const array FORBIDDEN_SUFFIXES = ['CloudTest', 'OnPremTest'];

    public function getNodeType(): string
    {
        return Class_::class;
    }

    /**
     * @param Class_ $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->name === null) {
            return [];
        }

        $className = $node->name->toString();

        foreach (self::FORBIDDEN_SUFFIXES as $suffix) {
            if (str_ends_with($className, $suffix)) {
                return [
                    RuleErrorBuilder::message(\sprintf(
                        "The test class %s must not be split by platform: test the Cloud and on-premise cases in the block's own test file.",
                        $className,
                    ))
                        ->identifier('test.platformSplit')
                        ->build(),
                ];
            }
        }

        return [];
    }
}
