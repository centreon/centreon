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

namespace Tools\PhpStan\Tests\CustomRules\ArchitectureRules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\PhpStan\CustomRules\ArchitectureRules\TransformerWithoutIoRule;

/**
 * @extends RuleTestCase<TransformerWithoutIoRule>
 */
final class TransformerWithoutIoRuleTest extends RuleTestCase
{
    public function testReportsTransformersInjectingIo(): void
    {
        $this->analyse([__DIR__ . '/Fixture/transformer_io.php.inc'], [
            ['The transformer FixtureApp\Io\Host\Infrastructure\FetchingTransformer injects FixtureApp\Io\Host\Domain\Repository\HostRepository: a transformer does no I/O, fetch what it maps before calling it.', 49],
            ['The transformer FixtureApp\Io\Host\Infrastructure\FetchingTransformer injects FixtureApp\Io\Shared\Domain\InMemoryVault: a transformer does no I/O, fetch what it maps before calling it.', 49],
            ['The transformer FixtureApp\Io\Host\Infrastructure\ConcreteRepositoryTransformer injects FixtureApp\Io\Host\Infrastructure\DbalHostRepository: a transformer does no I/O, fetch what it maps before calling it.', 65],
        ]);
    }

    protected function getRule(): Rule
    {
        return new TransformerWithoutIoRule(
            \FixtureApp\Io\Shared\Infrastructure\TransformerInterface::class,
            [\FixtureApp\Io\Shared\Domain\VaultInterface::class],
            ['\\Domain\\Repository\\'],
        );
    }
}
