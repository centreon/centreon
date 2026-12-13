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

namespace App\MonitoringConfiguration\Domain\Aggregate\Media;

use Webmozart\Assert\Assert;

/**
 * The file name of a media in its folder, extension included (`logo.png`). Names already stored are taken as
 * they are; a name given to a new or renamed file goes through {@see fromUploadedFilename()} or
 * {@see withBaseName()}, which only produce names safe to serve: one extension among the image formats, and a
 * base name made of letters, digits, `_` and `-`, so no hidden file, no path and no second extension.
 */
final readonly class MediaName
{
    public const MIN_LENGTH = 1;
    public const MAX_LENGTH = 255;

    // D: "$" must not match before a trailing newline
    public const BASE_NAME_PATTERN = '/^[a-zA-Z0-9_-]+$/D';

    /**
     * Letters with diacritics are replaced by their plain letter, as legacy did, so that `Écran.png` keeps
     * a readable name.
     */
    private const TRANSLITERATIONS = [
        '/[áàâãªäå]/u' => 'a', '/[ÁÀÂÃÄÅ]/u' => 'A', '/[íìîï]/u' => 'i', '/[ÍÌÎÏ]/u' => 'I',
        '/[éèêë]/u' => 'e', '/[ÉÈÊË]/u' => 'E', '/[óòôõºöø]/u' => 'o', '/[ÓÒÔÕÖØ]/u' => 'O',
        '/[úùûü]/u' => 'u', '/[ÚÙÛÜ]/u' => 'U', '/ç/u' => 'c', '/Ç/u' => 'C', '/ñ/u' => 'n', '/Ñ/u' => 'N',
        '/ß/u' => 'ss', '/[ýÿ]/u' => 'y', '/Ý/u' => 'Y', '/æ/u' => 'ae', '/Æ/u' => 'AE', '/œ/u' => 'oe', '/Œ/u' => 'OE',
    ];

    public string $value;

    public function __construct(string $value)
    {
        $value = trim($value);
        Assert::lengthBetween($value, self::MIN_LENGTH, self::MAX_LENGTH);
        $this->value = $value;
    }

    /**
     * The name a file sent by a user is stored under: its extension, lower-cased, must be an image format;
     * every character of its base name that is not a letter, a digit, `_` or `-` becomes `_`, dots of a
     * second extension included (`report.php.png` gives `report_php.png`).
     *
     * @throws \InvalidArgumentException when the extension is not an image format or nothing is left of the base name
     */
    public static function fromUploadedFilename(string $filename): self
    {
        // A browser may send a path on some platforms: only the last segment names the file.
        $filename = basename(str_replace('\\', '/', trim($filename)));
        $extension = MediaExtensionEnum::fromFilename($filename);
        Assert::notNull($extension, 'The file must be a PNG, JPEG, GIF or SVG image.');

        $baseName = mb_substr($filename, 0, (int) mb_strrpos($filename, '.'));
        $baseName = (string) preg_replace(array_keys(self::TRANSLITERATIONS), array_values(self::TRANSLITERATIONS), $baseName);
        $baseName = (string) preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName);
        Assert::notEmpty(trim($baseName, '_'), 'The file name must contain at least one letter or digit.');

        return self::compose($baseName, $extension->value);
    }

    /**
     * Whether a file found on disk has a name an upload could have produced: a base name of letters, digits,
     * `_` and `-`, and a single image extension, whatever its case.
     */
    public static function isSafe(string $filename): bool
    {
        $position = mb_strrpos($filename, '.');

        return $position !== false
            && MediaExtensionEnum::fromFilename($filename) instanceof MediaExtensionEnum
            && preg_match(self::BASE_NAME_PATTERN, mb_substr($filename, 0, $position)) === 1
            && mb_strlen($filename) <= self::MAX_LENGTH;
    }

    /**
     * Whether the stored name names a file of its folder, and nothing else: legacy let some through that hold a
     * path, which no file operation may follow.
     */
    public function isPlainFileName(): bool
    {
        return basename(str_replace('\\', '/', $this->value)) === $this->value
            && ! in_array($this->value, ['.', '..'], true)
            && ! str_contains($this->value, "\0");
    }

    /**
     * The same file under another base name: the extension is kept, so a rename never changes the format.
     *
     * @throws \InvalidArgumentException when the base name holds anything but letters, digits, `_` and `-`
     */
    public function withBaseName(string $baseName): self
    {
        return self::compose($baseName, $this->extensionAsStored());
    }

    /**
     * The name without its extension, as legacy stores it in `img_name`.
     */
    public function baseName(): string
    {
        $position = mb_strrpos($this->value, '.');

        return $position === false || $position === 0 ? $this->value : mb_substr($this->value, 0, $position);
    }

    public function extension(): ?MediaExtensionEnum
    {
        return MediaExtensionEnum::fromFilename($this->value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    private static function compose(string $baseName, string $extension): self
    {
        Assert::regex($baseName, self::BASE_NAME_PATTERN, 'The name may only contain letters, digits, "_" and "-".');

        return new self($extension === '' ? $baseName : $baseName . '.' . $extension);
    }

    private function extensionAsStored(): string
    {
        $baseName = $this->baseName();

        return $baseName === $this->value ? '' : mb_substr($this->value, mb_strlen($baseName) + 1);
    }
}
