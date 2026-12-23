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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResourceAccessTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(ResourceAccess): ResourceAccess}>
     */
    public static function provideChanges(): iterable
    {
        yield 'name' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(name: new ResourceAccessName('Guests'))];

        yield 'description' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(description: 'other')];

        yield 'comment' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(comment: 'other')];

        yield 'access groups' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(accessGroupIds: [10, 11])];

        yield 'targets' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(targets: new ResourceAccessTargets(['hosts' => [21]]))];

        yield 'type included as a whole' => [static fn (ResourceAccess $resourceAccess): ResourceAccess => $resourceAccess->with(targets: new ResourceAccessTargets(['hosts' => [20]], ['host_groups' => true]))];
    }

    /**
     * @param \Closure(ResourceAccess): ResourceAccess $change
     */
    #[DataProvider('provideChanges')]
    public function testAnyPropertyMakesTheContentDifferent(\Closure $change): void
    {
        $resourceAccess = $this->createResourceAccess();

        self::assertFalse($resourceAccess->hasSameContentAs($change($resourceAccess)));
    }

    public function testTheStatusIsNotPartOfTheContent(): void
    {
        $resourceAccess = $this->createResourceAccess();

        self::assertTrue($resourceAccess->hasSameContentAs($resourceAccess->with(isActivated: false)));
    }

    public function testACopyDiffersByItsNameOnlyAndHasNoIdYet(): void
    {
        $resourceAccess = $this->createResourceAccess();
        $copy = $resourceAccess->duplicate(new ResourceAccessName('Copy'));

        self::assertTrue($copy->hasSameContentAs($resourceAccess->with(name: new ResourceAccessName('Copy'))));
        self::assertSame($resourceAccess->isActivated, $copy->isActivated);

        $this->expectException(MissingIdException::class);
        $copy->id();
    }

    private function createResourceAccess(): ResourceAccess
    {
        return new ResourceAccess(new ResourceAccessId(1), new ResourceAccessName('Operators'), 'description', 'comment', true, [10], new ResourceAccessTargets(['hosts' => [20]]));
    }
}
