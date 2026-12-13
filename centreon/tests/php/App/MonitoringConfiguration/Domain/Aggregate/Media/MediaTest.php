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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    public function testItHoldsItsFileFolderAndComment(): void
    {
        $media = $this->media(comment: 'Company logo');

        self::assertSame(7, $media->id()->value);
        self::assertSame('logo.png', $media->name->value);
        self::assertSame('logos', $media->directory->value);
        self::assertSame(3, $media->directoryId->value);
        self::assertSame('Company logo', $media->comment);
    }

    public function testABlankCommentIsNoComment(): void
    {
        self::assertNull($this->media(comment: "  \n ")->comment);
        self::assertNull($this->media(comment: '')->comment);
    }

    public function testACommentIsKeptAsWritten(): void
    {
        self::assertSame(' spaced ', $this->media(comment: ' spaced ')->comment);
    }

    public function testACommentOverTheMaxLengthIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->media(comment: str_repeat('a', Media::COMMENT_MAX_LENGTH + 1));
    }

    public function testACommentOfTheMaxLengthIsAccepted(): void
    {
        $comment = str_repeat('a', Media::COMMENT_MAX_LENGTH);

        self::assertSame($comment, $this->media(comment: $comment)->comment);
    }

    public function testRenamingKeepsItsIdAndFolder(): void
    {
        $media = $this->media();

        $media->rename(new MediaName('brand.png'));

        self::assertSame('brand.png', $media->name->value);
        self::assertSame(7, $media->id()->value);
        self::assertSame(3, $media->directoryId->value);
    }

    public function testMovingTakesTheFolderIdAndNameAndKeepsItsId(): void
    {
        $media = $this->media();

        $media->moveTo(new MediaFolder(new MediaDirectoryId(9), new MediaDirectory('icons')));

        self::assertSame(9, $media->directoryId->value);
        self::assertSame('icons', $media->directory->value);
        self::assertSame(7, $media->id()->value);
        self::assertSame('logo.png', $media->name->value);
        self::assertTrue($media->isIn(new MediaDirectoryId(9)));
        self::assertFalse($media->isIn(new MediaDirectoryId(3)));
    }

    public function testItsFolderNameIsItsDirectoryUnlessToldOtherwise(): void
    {
        $plain = new Media(new MediaId(1), new MediaName('a.png'), new MediaDirectory('logos'), new MediaDirectoryId(3));
        $legacy = new Media(new MediaId(2), new MediaName('a.png'), new MediaDirectory('brand_dir'), new MediaDirectoryId(4), null, new MediaDirectory('Brand'));

        self::assertSame('logos', $plain->folderName->value);
        self::assertSame('brand_dir', $legacy->directory->value);
        self::assertSame('Brand', $legacy->folderName->value);
    }

    public function testMovingIntoALegacyFolderTakesItsDirectoryAndItsName(): void
    {
        $media = new Media(new MediaId(1), new MediaName('a.png'), new MediaDirectory('logos'), new MediaDirectoryId(3));

        $media->moveTo(new MediaFolder(new MediaDirectoryId(4), new MediaDirectory('Brand'), null, new MediaDirectory('brand_dir')));

        self::assertSame('brand_dir', $media->directory->value);
        self::assertSame('Brand', $media->folderName->value);
    }

    public function testChangingTheCommentNormalizesItLikeTheConstructor(): void
    {
        $media = $this->media(comment: 'before');

        $media->changeComment('after');
        self::assertSame('after', $media->comment);

        $media->changeComment('   ');
        self::assertNull($media->comment);

        $media->changeComment(null);
        self::assertNull($media->comment);
    }

    public function testChangingTheCommentRefusesOneOverTheMaxLength(): void
    {
        $media = $this->media(comment: 'kept');

        try {
            $media->changeComment(str_repeat('a', Media::COMMENT_MAX_LENGTH + 1));
            self::fail('The comment should have been refused.');
        } catch (\InvalidArgumentException) {
            self::assertSame('kept', $media->comment);
        }
    }

    private function media(?string $comment = null): Media
    {
        return new Media(new MediaId(7), new MediaName('logo.png'), new MediaDirectory('logos'), new MediaDirectoryId(3), $comment);
    }
}
