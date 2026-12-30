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

namespace Tools\PhpStan\CustomRules\MiscRules;

use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports the @ error-control operator, except on a deprecation notice
 * (trigger_error(..., E_USER_DEPRECATED)), the PHP and Symfony idiom.
 *
 * @implements Rule<ErrorSuppress>
 */
final class NoErrorSuppressionRule implements Rule
{
    public function getNodeType(): string
    {
        return ErrorSuppress::class;
    }

    /**
     * @param ErrorSuppress $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->isDeprecationNotice($node->expr)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Do not silence an error with the @ operator: check the precondition, test the result and throw, or use an API that throws.',
            )
                ->identifier('errorSuppression.forbidden')
                ->build(),
        ];
    }

    private function isDeprecationNotice(Node\Expr $expr): bool
    {
        if (! $expr instanceof FuncCall || ! $expr->name instanceof Name || $expr->name->toLowerString() !== 'trigger_error') {
            return false;
        }

        foreach ($expr->getArgs() as $position => $arg) {
            $isLevel = $arg->name !== null ? $arg->name->toString() === 'error_level' : $position === 1;
            if ($isLevel) {
                return $arg->value instanceof ConstFetch && $arg->value->name->toString() === 'E_USER_DEPRECATED';
            }
        }

        return false;
    }
}
