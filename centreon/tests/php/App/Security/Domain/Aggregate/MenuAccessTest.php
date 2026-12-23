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

use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Aggregate\MenuPageRightEnum;
use App\Security\Domain\Aggregate\MenuPageRights;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MenuAccessTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(MenuAccess): MenuAccess}>
     */
    public static function provideChanges(): iterable
    {
        yield 'name' => [static fn (MenuAccess $menuAccess): MenuAccess => $menuAccess->with(name: new MenuAccessName('Guests'))];

        yield 'alias' => [static fn (MenuAccess $menuAccess): MenuAccess => $menuAccess->with(alias: 'other')];

        yield 'comment' => [static fn (MenuAccess $menuAccess): MenuAccess => $menuAccess->with(comment: 'other')];

        yield 'access groups' => [static fn (MenuAccess $menuAccess): MenuAccess => $menuAccess->with(accessGroupIds: [10, 11])];

        yield 'right on a page' => [static fn (MenuAccess $menuAccess): MenuAccess => $menuAccess->with(pageRights: new MenuPageRights([20 => MenuPageRightEnum::ReadWrite]))];
    }

    /**
     * @param \Closure(MenuAccess): MenuAccess $change
     */
    #[DataProvider('provideChanges')]
    public function testAnyPropertyMakesTheContentDifferent(\Closure $change): void
    {
        $menuAccess = $this->createMenuAccess();

        self::assertFalse($menuAccess->hasSameContentAs($change($menuAccess)));
    }

    public function testTheStatusIsNotPartOfTheContent(): void
    {
        $menuAccess = $this->createMenuAccess();

        self::assertTrue($menuAccess->hasSameContentAs($menuAccess->with(isActivated: false)));
    }

    public function testACopyDiffersByItsNameOnlyAndHasNoIdYet(): void
    {
        $menuAccess = $this->createMenuAccess();
        $copy = $menuAccess->duplicate(new MenuAccessName('Copy'));

        self::assertTrue($copy->hasSameContentAs($menuAccess->with(name: new MenuAccessName('Copy'))));
        self::assertSame($menuAccess->isActivated, $copy->isActivated);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    private function createMenuAccess(): MenuAccess
    {
        return new MenuAccess(new MenuAccessId(1), new MenuAccessName('Operators'), 'alias', 'comment', true, [10], new MenuPageRights([20 => MenuPageRightEnum::ReadOnly]));
    }
}
