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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaNameTest extends TestCase
{
    public function testAcceptsAValidName(): void
    {
        self::assertSame('logo.png', (new MediaName('logo.png'))->value);
    }

    public function testAcceptsExactlyTheMinLength(): void
    {
        self::assertSame('a', (new MediaName('a'))->value);
    }

    public function testAcceptsExactlyTheMaxLength(): void
    {
        $name = str_repeat('a', MediaName::MAX_LENGTH);

        self::assertSame($name, (new MediaName($name))->value);
    }

    public function testTrimsLeadingAndTrailingWhitespace(): void
    {
        self::assertSame('logo.png', (new MediaName('  logo.png  '))->value);
    }

    public function testRejectsANameThatIsOnlyWhitespace(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaName('   ');
    }

    public function testRejectsAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaName('');
    }

    public function testRejectsANameOverTheMaxLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MediaName(str_repeat('a', MediaName::MAX_LENGTH + 1));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUploadedFilenames(): iterable
    {
        yield 'a plain name' => ['logo.png', 'logo.png'];

        yield 'an upper-case extension, lower-cased' => ['Logo.PNG', 'Logo.png'];

        yield 'every image format' => ['a.jpeg', 'a.jpeg'];

        yield 'letters with diacritics' => ['Écran_çà.svg', 'Ecran_ca.svg'];

        yield 'spaces and punctuation' => ['my logo (v2)!.gif', 'my_logo__v2__.gif'];

        yield 'a second extension' => ['shell.php.png', 'shell_php.png'];

        yield 'a relative path' => ['../../x.png', 'x.png'];

        yield 'a Windows path' => ['C:\\Users\\me\\b.jpg', 'b.jpg'];

        yield 'a hidden file' => ['.htaccess.png', '_htaccess.png'];

        yield 'surrounding whitespace' => ["  logo.png \n", 'logo.png'];
    }

    #[DataProvider('provideUploadedFilenames')]
    public function testAnUploadedFilenameIsStoredUnderASafeName(string $filename, string $expected): void
    {
        self::assertSame($expected, MediaName::fromUploadedFilename($filename)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedUploadedFilenames(): iterable
    {
        yield 'a script' => ['shell.php'];

        yield 'an archive' => ['images.zip'];

        yield 'a compressed SVG' => ['logo.svgz'];

        yield 'no extension' => ['logo'];

        yield 'an extension only' => ['.png'];

        yield 'nothing left of the base name' => ['@@@.png'];

        yield 'underscores only' => ['___.png'];

        yield 'too long' => [str_repeat('a', MediaName::MAX_LENGTH) . '.png'];
    }

    #[DataProvider('provideRefusedUploadedFilenames')]
    public function testAnUploadedFilenameThatCannotNameAnImageIsRefused(string $filename): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MediaName::fromUploadedFilename($filename);
    }

    public function testARenameKeepsTheExtension(): void
    {
        self::assertSame('new-name.svg', (new MediaName('old.svg'))->withBaseName('new-name')->value);
    }

    public function testARenameKeepsAnUpperCaseExtensionAsStored(): void
    {
        self::assertSame('new.PNG', (new MediaName('OLD.PNG'))->withBaseName('new')->value);
    }

    public function testARenameOfANameWithoutExtensionAddsNone(): void
    {
        self::assertSame('new', (new MediaName('legacy'))->withBaseName('new')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedBaseNames(): iterable
    {
        yield 'empty' => [''];

        yield 'a dot, as a second extension' => ['logo.php'];

        yield 'a slash' => ['../logo'];

        yield 'a space' => ['my logo'];

        yield 'a backslash' => ['a\\b'];

        yield 'a trailing newline' => ["logo\n"];
    }

    #[DataProvider('provideRefusedBaseNames')]
    public function testARenameRefusesAnUnsafeBaseName(string $baseName): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MediaName('logo.png'))->withBaseName($baseName);
    }

    public function testARenameRefusesANameOverTheMaxLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MediaName('logo.png'))->withBaseName(str_repeat('a', MediaName::MAX_LENGTH - 3));
    }

    public function testTheBaseNameLeavesOutTheLastExtension(): void
    {
        self::assertSame('logo', (new MediaName('logo.png'))->baseName());
        self::assertSame('archive.tar', (new MediaName('archive.tar.png'))->baseName());
        self::assertSame('legacy', (new MediaName('legacy'))->baseName());
        // a leading dot does not start an extension
        self::assertSame('.hidden', (new MediaName('.hidden'))->baseName());
    }

    public function testTheExtensionIsReadWhateverItsCase(): void
    {
        self::assertSame(MediaExtensionEnum::Png, (new MediaName('LOGO.PNG'))->extension());
        self::assertNull((new MediaName('notes.txt'))->extension());
        self::assertNull((new MediaName('legacy'))->extension());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideFilesFoundOnDisk(): iterable
    {
        yield 'a name an upload produces' => ['my-logo_2.png', true];

        yield 'an upper-case extension' => ['LOGO.SVG', true];

        yield 'a space' => ['my logo.png', false];

        yield 'a second extension' => ['shell.php.png', false];

        yield 'a hidden file' => ['.logo.png', false];

        yield 'no extension' => ['logo', false];

        yield 'another format' => ['notes.txt', false];

        yield 'a diacritic' => ['écran.png', false];

        yield 'too long' => [str_repeat('a', MediaName::MAX_LENGTH) . '.png', false];
    }

    #[DataProvider('provideFilesFoundOnDisk')]
    public function testIsSafeTellsTheNamesAnUploadCouldHaveProduced(string $filename, bool $expected): void
    {
        self::assertSame($expected, MediaName::isSafe($filename));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideStoredNames(): iterable
    {
        yield 'a file name' => ['logo.png', true];

        yield 'a name with spaces' => ['my logo.png', true];

        yield 'a path' => ['sub/logo.png', false];

        yield 'a parent path' => ['../logo.png', false];

        yield 'a Windows path' => ['sub\\logo.png', false];

        yield 'the parent directory' => ['..', false];

        yield 'the directory itself' => ['.', false];
    }

    #[DataProvider('provideStoredNames')]
    public function testIsPlainFileNameTellsTheNamesNamingAFileOfTheFolder(string $name, bool $expected): void
    {
        self::assertSame($expected, (new MediaName($name))->isPlainFileName());
    }

    public function testIsSafeRefusesATrailingNewline(): void
    {
        self::assertFalse(MediaName::isSafe("logo\n.png"));
    }

    public function testEqualsComparesWithRegardToCase(): void
    {
        self::assertTrue((new MediaName('logo.png'))->equals(new MediaName('logo.png')));
        self::assertFalse((new MediaName('logo.png'))->equals(new MediaName('Logo.png')));
    }
}
