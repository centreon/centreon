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

/**
 * Reports a port in the wrong service folder: an interface in a Domain service namespace must take or
 * return a Domain type in one of its own signatures (otherwise it is a technical port, which lives in
 * the Application layer), and an Application service namespace holds no interface.
 *
 * @implements Rule<InClassNode>
 */
final readonly class PortsInServiceFoldersRule implements Rule
{
    public function __construct(
        private string $domainServicePattern,
        private string $applicationServicePattern,
        private string $domainTypePattern,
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
        if (! $class->isInterface()) {
            return [];
        }

        if (preg_match($this->applicationServicePattern, $class->getName()) === 1) {
            return [
                RuleErrorBuilder::message(\sprintf(
                    'The interface %s is in an Application service folder: a port whose signatures use a Domain type goes in Domain/Service, a technical port next to the handlers that call it.',
                    $class->getName(),
                ))
                    ->identifier('port.placement')
                    ->build(),
            ];
        }

        if (preg_match($this->domainServicePattern, $class->getName()) !== 1 || $this->usesDomainType($class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf(
                'The port %s takes or returns no Domain type: a technical port lives in the Application layer.',
                $class->getName(),
            ))
                ->identifier('port.placement')
                ->build(),
        ];
    }

    private function usesDomainType(ClassReflection $class): bool
    {
        foreach ($class->getNativeReflection()->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $class->getName()) {
                continue;
            }
            $variant = $class->getNativeMethod($method->getName())->getOnlyVariant();
            $types = [$variant->getReturnType()];
            foreach ($variant->getParameters() as $parameter) {
                $types[] = $parameter->getType();
            }
            foreach ($types as $type) {
                foreach ($type->getReferencedClasses() as $referenced) {
                    if (preg_match($this->domainTypePattern, $referenced) === 1) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
