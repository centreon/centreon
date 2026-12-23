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

namespace Tests\App\Security\Domain\Aggregate;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccessGroupTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(AccessGroup): AccessGroup}>
     */
    public static function provideChanges(): iterable
    {
        yield 'name' => [static fn (AccessGroup $accessGroup): AccessGroup => $accessGroup->with(name: new AccessGroupName('Guests'))];

        yield 'alias' => [static fn (AccessGroup $accessGroup): AccessGroup => $accessGroup->with(alias: 'other')];

        yield 'links' => [static fn (AccessGroup $accessGroup): AccessGroup => $accessGroup->with(links: [AccessGroupLinkTypeEnum::Contact->value => [1, 2]])];
    }

    /**
     * @param \Closure(AccessGroup): AccessGroup $change
     */
    #[DataProvider('provideChanges')]
    public function testAnyPropertyMakesTheContentDifferent(\Closure $change): void
    {
        $accessGroup = $this->createAccessGroup();

        self::assertFalse($accessGroup->hasSameContentAs($change($accessGroup)));
    }

    public function testTheStatusIsNotPartOfTheContent(): void
    {
        $accessGroup = $this->createAccessGroup();

        self::assertTrue($accessGroup->hasSameContentAs($accessGroup->with(isActivated: false)));
    }

    public function testACopyDiffersByItsNameOnlyAndHasNoIdYet(): void
    {
        $accessGroup = $this->createAccessGroup();
        $copy = $accessGroup->duplicate(new AccessGroupName('Copy'));

        self::assertTrue($copy->hasSameContentAs($accessGroup->with(name: new AccessGroupName('Copy'))));
        self::assertSame($accessGroup->isActivated, $copy->isActivated);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    private function createAccessGroup(): AccessGroup
    {
        return new AccessGroup(new AccessGroupId(1), new AccessGroupName('Operators'), 'alias', true, new AccessGroupLinks([AccessGroupLinkTypeEnum::Contact->value => [1]]));
    }
}
