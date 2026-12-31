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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class HostCategoryTest extends TestCase
{
    public function testWithKeepsWhatIsNotProvided(): void
    {
        $category = $this->category();

        $copy = $category->with(name: new HostCategoryName('windows'), isActivated: false);

        self::assertSame(3, $copy->id()->value);
        self::assertSame('windows', $copy->name->value);
        self::assertFalse($copy->isActivated);
        self::assertSame('Linux', $copy->alias?->value);
        self::assertSame('Every distribution', $copy->comment?->value);
        self::assertEquals($category->hostIds, $copy->hostIds);
        self::assertEquals($category->hostTemplateIds, $copy->hostTemplateIds);
    }

    public function testWithClearsTheComment(): void
    {
        self::assertNull($this->category()->with(comment: null)->comment);
    }

    public function testTheActivationIsNotADetail(): void
    {
        $category = $this->category();

        self::assertTrue($category->with(isActivated: false)->hasSameDetailsAs($category));
    }

    public function testTheLinksAreComparedAsSets(): void
    {
        $category = $this->category();

        self::assertTrue($category->with(
            hostIds: new Collection([new HostId(2), new HostId(1)], HostId::class),
        )->hasSameDetailsAs($category));
    }

    public function testEveryOtherPropertyIsADetail(): void
    {
        $category = $this->category();

        self::assertFalse($category->with(name: new HostCategoryName('windows'))->hasSameDetailsAs($category));
        self::assertFalse($category->with(alias: new HostCategoryAlias('Windows'))->hasSameDetailsAs($category));
        self::assertFalse($category->with(comment: null)->hasSameDetailsAs($category));
        self::assertFalse($category->with(hostIds: new Collection([new HostId(1)], HostId::class))->hasSameDetailsAs($category));
        self::assertFalse($category->with(
            hostTemplateIds: new Collection([], HostTemplateId::class),
        )->hasSameDetailsAs($category));
    }

    private function category(): HostCategory
    {
        return new HostCategory(
            id: new HostCategoryId(3),
            name: new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux'),
            comment: new HostCategoryComment('Every distribution'),
            hostIds: new Collection([new HostId(1), new HostId(2)], HostId::class),
            hostTemplateIds: new Collection([new HostTemplateId(5)], HostTemplateId::class),
        );
    }
}
