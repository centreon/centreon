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
use Tools\PhpStan\CustomRules\ArchitectureRules\TransformerNamedAfterOutputRule;

/**
 * @extends RuleTestCase<TransformerNamedAfterOutputRule>
 */
final class TransformerNamedAfterOutputRuleTest extends RuleTestCase
{
    public function testReportsTransformersNotNamedAfterTheirOutput(): void
    {
        $this->analyse([__DIR__ . '/Fixture/transformer_names.php.inc'], [
            ['The transformer FixtureApp\Host\Infrastructure\DbalHostTransformer outputs FixtureApp\Host\Domain\Host: name it HostTransformer.', 48],
            ['The transformer FixtureApp\Host\Infrastructure\ResourceHostTransformer outputs FixtureApp\Host\Infrastructure\ApiPlatform\HostResource: name it HostResourceTransformer.', 59],
        ]);
    }

    protected function getRule(): Rule
    {
        return new TransformerNamedAfterOutputRule(\FixtureApp\Host\Infrastructure\TransformerInterface::class);
    }
}
