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
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a read of the current time outside Psr\Clock\ClockInterface, in the namespaces matching
 * one of the configured patterns: new DateTime(Immutable)() or ('now'), time(), date() without a timestamp.
 *
 * @implements Rule<Expr>
 */
final readonly class CurrentTimeFromClockRule implements Rule
{
    private const array DATE_CLASSES = ['datetime', 'datetimeimmutable'];

    /**
     * @param list<string> $namespacePatterns regular expressions matched against the namespace
     */
    public function __construct(
        private array $namespacePatterns = [],
    ) {
    }

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $call = match (true) {
            $node instanceof New_ => $this->newNow($node),
            $node instanceof FuncCall => $this->functionNow($node),
            default => null,
        };

        if ($call === null || ! $this->isTargeted($scope->getNamespace() ?? '')) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'Do not read the current time with %s: inject Psr\Clock\ClockInterface, or receive the time as a parameter.',
                $call,
            ))
                ->identifier('clock.now')
                ->build(),
        ];
    }

    private function newNow(New_ $node): ?string
    {
        if (! $node->class instanceof Name || ! \in_array($node->class->toLowerString(), self::DATE_CLASSES, true)) {
            return null;
        }

        $args = $node->getArgs();
        if ($args === []) {
            return \sprintf('new %s()', $node->class->toString());
        }

        $first = $args[0]->value;

        return $first instanceof String_ && mb_strtolower($first->value) === 'now'
            ? \sprintf("new %s('now')", $node->class->toString())
            : null;
    }

    private function functionNow(FuncCall $node): ?string
    {
        if (! $node->name instanceof Name) {
            return null;
        }

        return match ($node->name->toLowerString()) {
            'time' => 'time()',
            'date' => \count($node->getArgs()) === 1 ? 'date() without a timestamp' : null,
            default => null,
        };
    }

    private function isTargeted(string $namespace): bool
    {
        foreach ($this->namespacePatterns as $pattern) {
            if (preg_match($pattern, $namespace) === 1) {
                return true;
            }
        }

        return false;
    }
}
