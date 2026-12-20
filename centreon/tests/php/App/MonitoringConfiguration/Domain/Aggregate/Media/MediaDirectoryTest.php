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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaDirectoryTest extends TestCase
{
    public function testAcceptsAValidDirectory(): void
    {
        self::assertSame('general', (new MediaDirectory('general'))->value);
    }

    public function testAcceptsDashesAndUnderscores(): void
    {
        self::assertSame('my-folder_1', (new MediaDirectory('my-folder_1'))->value);
    }

    public function testAcceptsExactlyTheMaxLength(): void
    {
        $directory = str_repeat('a', MediaDirectory::MAX_LENGTH);

        self::assertSame($directory, (new MediaDirectory($directory))->value);
    }

    public function testRejectsAnEmptyDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory('');
    }

    public function testRejectsADirectoryOverTheMaxLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory(str_repeat('a', MediaDirectory::MAX_LENGTH + 1));
    }

    public function testRejectsASlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory('foo/bar');
    }

    public function testDefinesExactlyTheSystemFoldersShippedWithCentreon(): void
    {
        // must stay equal to Core\Media\Domain\Model\ImageFolder\ImageFolder::SYSTEM_FOLDER_NAMES;
        // read at runtime, as static analysis already knows the value and would call it always true
        $systemNames = (new \ReflectionClassConstant(MediaDirectory::class, 'SYSTEM_NAMES'))->getValue();

        self::assertSame(['centreon-map', 'dashboards', 'ppm'], $systemNames);
    }

    public function testRejectsATrailingNewline(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory("logos\n");
    }

    public function testRejectsASpace(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory('foo bar');
    }

    public function testRejectsADot(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaDirectory('cisco.v2');
    }

    public function testAStoredDirectoryKeepsANameLegacyAcceptedButIsNotManageable(): void
    {
        foreach (['cisco.v2', 'my icons', 'Réseau'] as $value) {
            $directory = MediaDirectory::stored($value);

            self::assertSame($value, $directory->value);
            self::assertFalse($directory->isManageable(), "\"{$value}\" must not reach a file operation.");
        }
    }

    public function testAStoredDirectoryOfAValidNameIsManageable(): void
    {
        self::assertTrue(MediaDirectory::stored('logos')->isManageable());
        self::assertTrue((new MediaDirectory('logos'))->isManageable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValuesThatAreNoSinglePathSegment(): iterable
    {
        yield 'empty' => [''];

        yield 'slash' => ['foo/bar'];

        yield 'backslash' => ['foo\bar'];

        yield 'null byte' => ["foo\0bar"];

        yield 'current directory' => ['.'];

        yield 'parent directory' => ['..'];

        yield 'over the max length' => [str_repeat('a', MediaDirectory::MAX_LENGTH + 1)];
    }

    #[DataProvider('provideValuesThatAreNoSinglePathSegment')]
    public function testAStoredDirectoryIsStillASinglePathSegment(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MediaDirectory::stored($value);
    }

    public function testASystemFolderIsMatchedExactly(): void
    {
        self::assertTrue((new MediaDirectory('dashboards'))->isSystem());
        self::assertTrue((new MediaDirectory('centreon-map'))->isSystem());
        self::assertTrue((new MediaDirectory('ppm'))->isSystem());
        // the case differs: a folder of its own on disk
        self::assertFalse((new MediaDirectory('PPM'))->isSystem());
        self::assertFalse((new MediaDirectory('logos'))->isSystem());
    }

    public function testEqualsComparesWithRegardToCase(): void
    {
        self::assertTrue((new MediaDirectory('logos'))->equals(new MediaDirectory('logos')));
        self::assertFalse((new MediaDirectory('logos'))->equals(new MediaDirectory('Logos')));
    }
}
