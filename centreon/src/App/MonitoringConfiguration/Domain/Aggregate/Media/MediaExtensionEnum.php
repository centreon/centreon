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

/**
 * The image formats a media may be stored in. Matched case-insensitively against a file name, since files
 * already on disk may carry an upper-case extension.
 */
enum MediaExtensionEnum: string
{
    case Png = 'png';
    case Jpg = 'jpg';
    case Jpeg = 'jpeg';
    case Gif = 'gif';
    case Svg = 'svg';

    public static function fromFilename(string $filename): ?self
    {
        $position = mb_strrpos($filename, '.');
        if ($position === false) {
            return null;
        }

        return self::tryFrom(mb_strtolower(mb_substr($filename, $position + 1)));
    }

    /**
     * The content type a file of this format must have, as detected from its bytes.
     */
    public function mimeType(): string
    {
        return match ($this) {
            self::Png => 'image/png',
            self::Jpg, self::Jpeg => 'image/jpeg',
            self::Gif => 'image/gif',
            self::Svg => 'image/svg+xml',
        };
    }

    public function isVector(): bool
    {
        return $this === self::Svg;
    }
}
