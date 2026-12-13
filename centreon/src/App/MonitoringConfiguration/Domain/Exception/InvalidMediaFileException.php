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

namespace App\MonitoringConfiguration\Domain\Exception;

/**
 * A file is not an image that may be stored. The message tells why, without the file's path.
 */
final class InvalidMediaFileException extends \RuntimeException
{
    public static function tooLarge(int $maxSize): self
    {
        return new self(sprintf('The file is larger than %s bytes.', number_format($maxSize, thousands_separator: ',')));
    }

    public static function empty(): self
    {
        return new self('The file is empty.');
    }

    public static function unreadable(): self
    {
        return new self('The file could not be read.');
    }

    public static function contentMismatch(string $extension): self
    {
        return new self(sprintf('The content of the file is not a %s image.', mb_strtoupper($extension)));
    }

    public static function undecodable(): self
    {
        return new self('The image could not be decoded.');
    }

    public static function invalidSvg(): self
    {
        return new self('The file is not a valid SVG image.');
    }
}
