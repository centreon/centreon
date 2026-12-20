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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaExtensionEnumTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?MediaExtensionEnum}>
     */
    public static function provideFilenames(): iterable
    {
        yield 'png' => ['a.png', MediaExtensionEnum::Png];

        yield 'upper-case' => ['A.JPG', MediaExtensionEnum::Jpg];

        yield 'mixed case' => ['a.JpEg', MediaExtensionEnum::Jpeg];

        yield 'gif' => ['a.gif', MediaExtensionEnum::Gif];

        yield 'svg' => ['a.svg', MediaExtensionEnum::Svg];

        yield 'the last extension counts' => ['a.png.php', null];

        yield 'another format' => ['a.bmp', null];

        yield 'no extension' => ['png', null];

        yield 'a trailing dot' => ['a.', null];
    }

    #[DataProvider('provideFilenames')]
    public function testItIsReadFromTheLastExtensionOfAFilename(string $filename, ?MediaExtensionEnum $expected): void
    {
        self::assertSame($expected, MediaExtensionEnum::fromFilename($filename));
    }

    public function testEachFormatHasTheContentTypeOfItsBytes(): void
    {
        self::assertSame('image/png', MediaExtensionEnum::Png->mimeType());
        self::assertSame('image/jpeg', MediaExtensionEnum::Jpg->mimeType());
        self::assertSame('image/jpeg', MediaExtensionEnum::Jpeg->mimeType());
        self::assertSame('image/gif', MediaExtensionEnum::Gif->mimeType());
        self::assertSame('image/svg+xml', MediaExtensionEnum::Svg->mimeType());
    }

    public function testOnlySvgIsAVectorFormat(): void
    {
        foreach (MediaExtensionEnum::cases() as $extension) {
            self::assertSame($extension === MediaExtensionEnum::Svg, $extension->isVector(), $extension->value);
        }
    }
}
