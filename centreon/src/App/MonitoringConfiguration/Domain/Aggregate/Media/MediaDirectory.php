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
 * The name of an image folder: the directory its files are stored in (`img/media/{directory}/{filename}`),
 * so it also composes a Media's public URL.
 */
final readonly class MediaDirectory
{
    public const MAX_LENGTH = 255;

    // D: "$" must not match before a trailing newline
    public const PATTERN = '/^[a-zA-Z0-9_-]+$/D';

    /**
     * Folders holding the media shipped with Centreon (dashboards, MAP, connectors). A user subject to
     * ACL can always read them, whatever their image folder access, which is why the folder
     * selectors do not offer them. Matched exactly (case-sensitive).
     *
     * Keep in sync with Core\Media\Domain\Model\ImageFolder\ImageFolder::SYSTEM_FOLDER_NAMES.
     */
    public const SYSTEM_NAMES = ['centreon-map', 'dashboards', 'ppm'];

    /**
     * @param bool $stored whether the value is read back as legacy stored it, see {@see stored()}
     */
    public function __construct(
        public string $value,
        bool $stored = false,
    ) {
        Assert::stringNotEmpty($value);
        Assert::maxLength($value, self::MAX_LENGTH);
        if (! $stored) {
            Assert::regex($value, self::PATTERN);

            return;
        }

        // one path segment all the same, so that the URL of its images stays under the media folder
        Assert::false(strpbrk($value, "/\\\0") !== false || in_array($value, ['.', '..'], true), 'A directory must be a single path segment.');
    }

    /**
     * A directory as read back from the database, which legacy may have given a name no folder may have now
     * ("cisco.v2", "my icons"): it still composes the URL of its images, but no file operation accepts it,
     * see {@see isManageable()}.
     */
    public static function stored(string $value): self
    {
        return new self($value, stored: true);
    }

    /**
     * Whether a folder may have it now, which the file operations require: a stored directory may not.
     */
    public function isManageable(): bool
    {
        return preg_match(self::PATTERN, $this->value) === 1;
    }

    /**
     * A folder holding media shipped with Centreon: no user lists, renames or deletes it; only a synchronization
     * registers its files.
     */
    public function isSystem(): bool
    {
        return in_array($this->value, self::SYSTEM_NAMES, true);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
