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
use PhpParser\Node\Stmt\Interface_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports an interface without the Interface suffix, in the namespaces matching one of the configured
 * patterns. An interface whose FQCN matches a no-suffix pattern (src/App domain repositories) must not
 * carry the suffix; a short name matching an exempt pattern (capability interfaces such as Comparable,
 * marker criteria) is free.
 *
 * @implements Rule<Interface_>
 */
final readonly class InterfaceSuffixRule implements Rule
{
    private const string SUFFIX = 'Interface';

    /**
     * @param list<string> $namespacePatterns regular expressions matched against the interface FQCN
     * @param list<string> $noSuffixPatterns regular expressions matched against the interface FQCN
     * @param list<string> $exemptPatterns regular expressions matched against the interface short name
     */
    public function __construct(
        private array $namespacePatterns = [],
        private array $noSuffixPatterns = [],
        private array $exemptPatterns = [],
    ) {
    }

    public function getNodeType(): string
    {
        return Interface_::class;
    }

    /**
     * @param Interface_ $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null || $node->name === null) {
            return [];
        }

        $fqcn = $node->namespacedName->toString();
        $shortName = $node->name->toString();
        if (! $this->matchesAny($this->namespacePatterns, $fqcn) || $this->matchesAny($this->exemptPatterns, $shortName)) {
            return [];
        }

        $hasSuffix = str_ends_with($shortName, self::SUFFIX);
        if ($this->matchesAny($this->noSuffixPatterns, $fqcn)) {
            return $hasSuffix ? [$this->error(\sprintf('The interface %s must not end with "Interface": a domain repository interface names a business concept.', $fqcn))] : [];
        }

        return $hasSuffix ? [] : [$this->error(\sprintf('The interface %s name must end with "Interface", so that its implementation takes the short name.', $fqcn))];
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

    private function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('interface.suffix')->build();
    }
}
