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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\Shared\Domain\Exception\MissingIdException;
use PHPUnit\Framework\TestCase;

final class MediaFolderTest extends TestCase
{
    public function testItHoldsItsNameAndComment(): void
    {
        $folder = new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('logos'), 'Brands');

        self::assertSame(4, $folder->id()->value);
        self::assertSame('logos', $folder->name->value);
        self::assertSame('Brands', $folder->comment);
    }

    public function testANewFolderHasNoIdYet(): void
    {
        $this->expectException(MissingIdException::class);

        (new MediaFolder(null, new MediaDirectory('logos')))->id();
    }

    public function testABlankCommentIsNoComment(): void
    {
        self::assertNull((new MediaFolder(null, new MediaDirectory('logos'), ' '))->comment);
    }

    public function testACommentOverTheMaxLengthIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaFolder(null, new MediaDirectory('logos'), str_repeat('a', MediaFolder::COMMENT_MAX_LENGTH + 1));
    }

    public function testRenamingKeepsItsId(): void
    {
        $folder = new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('logos'));

        $folder->rename(new MediaDirectory('brands'));

        self::assertSame('brands', $folder->name->value);
        self::assertSame(4, $folder->id()->value);
    }

    public function testItsDirectoryIsItsNameUnlessToldOtherwise(): void
    {
        self::assertSame('logos', (new MediaFolder(null, new MediaDirectory('logos')))->directory->value);
        self::assertSame('brand_dir', (new MediaFolder(null, new MediaDirectory('Brand'), null, new MediaDirectory('brand_dir')))->directory->value);
    }

    public function testRenamingALegacyFolderRenamesItsDirectoryAlike(): void
    {
        $folder = new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('Brand'), null, new MediaDirectory('brand_dir'));

        $folder->rename(new MediaDirectory('brand'));

        self::assertSame('brand', $folder->name->value);
        self::assertSame('brand', $folder->directory->value);
    }

    public function testAFolderWhoseDirectoryIsASystemOneIsASystemFolder(): void
    {
        self::assertTrue((new MediaFolder(null, new MediaDirectory('Maps'), null, new MediaDirectory('centreon-map')))->isSystem());
    }

    public function testChangingTheComment(): void
    {
        $folder = new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('logos'), 'before');

        $folder->changeComment('after');
        self::assertSame('after', $folder->comment);

        $folder->changeComment('');
        self::assertNull($folder->comment);
    }

    public function testASystemFolderIsToldByItsName(): void
    {
        self::assertTrue((new MediaFolder(null, new MediaDirectory('dashboards')))->isSystem());
        self::assertFalse((new MediaFolder(null, new MediaDirectory('Dashboards')))->isSystem());
    }
}
