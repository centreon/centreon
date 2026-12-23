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

use App\Security\Domain\Aggregate\AccessActionEnum;
use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActionAccessTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(ActionAccess): ActionAccess}>
     */
    public static function provideChanges(): iterable
    {
        yield 'name' => [static fn (ActionAccess $actionAccess): ActionAccess => $actionAccess->with(name: new ActionAccessName('Guests'))];

        yield 'description' => [static fn (ActionAccess $actionAccess): ActionAccess => $actionAccess->with(description: 'other')];

        yield 'access groups' => [static fn (ActionAccess $actionAccess): ActionAccess => $actionAccess->with(accessGroupIds: [10, 11])];

        yield 'actions' => [static fn (ActionAccess $actionAccess): ActionAccess => $actionAccess->with(actions: [AccessActionEnum::HostChecks])];
    }

    /**
     * @param \Closure(ActionAccess): ActionAccess $change
     */
    #[DataProvider('provideChanges')]
    public function testAnyPropertyMakesTheContentDifferent(\Closure $change): void
    {
        $actionAccess = $this->createActionAccess();

        self::assertFalse($actionAccess->hasSameContentAs($change($actionAccess)));
    }

    public function testTheStatusIsNotPartOfTheContent(): void
    {
        $actionAccess = $this->createActionAccess();

        self::assertTrue($actionAccess->hasSameContentAs($actionAccess->with(isActivated: false)));
    }

    public function testACopyDiffersByItsNameOnlyAndHasNoIdYet(): void
    {
        $actionAccess = $this->createActionAccess();
        $copy = $actionAccess->duplicate(new ActionAccessName('Copy'));

        self::assertTrue($copy->hasSameContentAs($actionAccess->with(name: new ActionAccessName('Copy'))));
        self::assertSame($actionAccess->isActivated, $copy->isActivated);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    private function createActionAccess(): ActionAccess
    {
        return new ActionAccess(new ActionAccessId(1), new ActionAccessName('Operators'), 'description', true, [10], [AccessActionEnum::TopCounter]);
    }
}
