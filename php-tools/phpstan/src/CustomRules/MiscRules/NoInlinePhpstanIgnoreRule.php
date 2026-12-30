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
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports every inline PHPStan suppression comment: a finding is fixed, or goes to the baseline.
 * Its errors are non-ignorable, so the comment it reports cannot silence it.
 *
 * @implements Rule<FileNode>
 */
final class NoInlinePhpstanIgnoreRule implements Rule
{
    private const string MARKER = '@phpstan-ignore';

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @param FileNode $node
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $code = file_get_contents($scope->getFile());
        if ($code === false || ! str_contains($code, self::MARKER)) {
            return [];
        }

        $errors = [];
        foreach (token_get_all($code) as $token) {
            if (! \is_array($token)) {
                continue;
            }
            if (! \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            foreach (explode("\n", $token[1]) as $offset => $line) {
                if (str_contains($line, self::MARKER)) {
                    $errors[] = RuleErrorBuilder::message(
                        'Do not suppress a PHPStan finding inline: fix it, or add it to the baseline and justify it in the pull request.',
                    )
                        ->identifier('phpstanIgnore.inline')
                        ->line($token[2] + $offset)
                        ->nonIgnorable()
                        ->build();
                }
            }
        }

        return $errors;
    }
}
