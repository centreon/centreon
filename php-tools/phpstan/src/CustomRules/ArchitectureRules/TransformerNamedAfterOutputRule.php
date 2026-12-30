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
 * Reports a transformer that is not named after the object it outputs: a class implementing the
 * configured transformer interface with an object output type Xxx must be named XxxTransformer.
 * The input format is given by the folder (Dbal/, ApiPlatform/), so no technology prefix is needed;
 * the Output suffix of an output DTO may be left out (XxxChoicesTransformer for XxxChoicesOutput).
 *
 * @implements Rule<InClassNode>
 */
final readonly class TransformerNamedAfterOutputRule implements Rule
{
    /**
     * @param class-string $transformerInterface
     */
    public function __construct(
        private string $transformerInterface,
        private string $outputTemplate = 'TTo',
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
        $ancestor = $class->getAncestorWithClassName($this->transformerInterface);
        if ($class->isInterface() || $class->isAbstract() || $ancestor === null || $class->getName() === $this->transformerInterface) {
            return [];
        }

        $output = $ancestor->getActiveTemplateTypeMap()->getType($this->outputTemplate);
        $outputClasses = $output?->getObjectClassNames() ?? [];
        if (\count($outputClasses) !== 1) {
            return [];
        }

        $outputShortName = mb_substr(mb_strrchr('\\' . $outputClasses[0], '\\') ?: '', 1);
        $expected = $outputShortName . 'Transformer';
        $shortName = mb_substr(mb_strrchr('\\' . $class->getName(), '\\') ?: '', 1);
        if (\in_array($shortName, [$expected, preg_replace('/Output$/', '', $outputShortName) . 'Transformer'], true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The transformer %s outputs %s: name it %s.',
                $class->getName(),
                $outputClasses[0],
                $expected,
            ))
                ->identifier('transformer.name')
                ->build(),
        ];
    }
}
