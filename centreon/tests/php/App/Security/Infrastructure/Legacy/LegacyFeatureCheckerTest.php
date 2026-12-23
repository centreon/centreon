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

namespace Tests\App\Security\Infrastructure\Legacy;

use App\Security\Infrastructure\Legacy\LegacyFeatureChecker;
use App\Shared\Infrastructure\Legacy\LegacyContainer;
use Core\Common\Infrastructure\FeatureFlags;
use PHPUnit\Framework\TestCase;

final class LegacyFeatureCheckerTest extends TestCase
{
    public function testItFollowsTheFlagsOfThePlatform(): void
    {
        $container = $this->createMock(LegacyContainer::class);
        $container->method('get')->with(FeatureFlags::class)->willReturn(new FeatureFlags(true, '{"cloud_only": 2, "on_premises_only": 1}'));
        $checker = new LegacyFeatureChecker($container);

        self::assertTrue($checker->isEnabled('cloud_only'));
        self::assertFalse($checker->isEnabled('on_premises_only'));
        self::assertFalse($checker->isEnabled('unknown'));
    }
}
