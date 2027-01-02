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

namespace Tests\App\Security\Domain\Aggregate\AccessOverview;

use App\Security\Domain\Aggregate\AccessOverview\GrantedRights;
use App\Security\Domain\Aggregate\AccessOverview\SectionRights;
use App\Security\Domain\Aggregate\AccessOverview\SensitiveRightEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GrantedRightsTest extends TestCase
{
    public function testItAddsUpTheRightsAndKeepsTheWidest(): void
    {
        self::assertEquals(
            new GrantedRights([1 => false, 20201 => true, 60101 => true], ['generate_cfg', 'top_counter']),
            GrantedRights::merge(
                new GrantedRights([1 => false, 20201 => true], ['generate_cfg']),
                new GrantedRights([20201 => false, 60101 => true], ['generate_cfg', 'top_counter']),
            ),
        );
        self::assertEquals(new GrantedRights(), GrantedRights::merge());
    }

    public function testItCountsThePagesOfEachSection(): void
    {
        self::assertEquals(
            [new SectionRights(2, 2, 1), new SectionRights(5, 1, 0)],
            (new GrantedRights([20201 => true, 204 => false, 50207 => false]))->bySection()->toArray(),
        );
    }

    #[DataProvider('sensitiveRights')]
    public function testItTellsASensitiveRight(SensitiveRightEnum $right, GrantedRights $rights, bool $isGiven): void
    {
        self::assertSame($isGiven, $right->isGivenBy($rights));
    }

    /**
     * @return iterable<string, array{SensitiveRightEnum, GrantedRights, bool}>
     */
    public static function sensitiveRights(): iterable
    {
        yield 'configuration, written' => [SensitiveRightEnum::ChangeConfiguration, new GrantedRights([60101 => true]), true];

        yield 'configuration, read only' => [SensitiveRightEnum::ChangeConfiguration, new GrantedRights([60101 => false]), false];

        yield 'deployment' => [SensitiveRightEnum::DeployConfiguration, new GrantedRights([], ['generate_cfg']), true];

        yield 'access rules, written' => [SensitiveRightEnum::ChangeAccessRules, new GrantedRights([50207 => true]), true];

        yield 'another administration page' => [SensitiveRightEnum::ChangeAccessRules, new GrantedRights([50118 => true]), false];
    }
}
