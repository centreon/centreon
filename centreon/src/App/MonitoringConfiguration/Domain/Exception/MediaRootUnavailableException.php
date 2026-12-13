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
 * The media root cannot be trusted to tell which images are gone: nothing is synchronized, so that a missing or
 * unmounted directory never empties the catalogue.
 */
final class MediaRootUnavailableException extends \RuntimeException
{
    public static function unreadable(): self
    {
        return new self('The images directory is missing or cannot be read: nothing was synchronized.');
    }

    public static function empty(): self
    {
        return new self('The images directory holds no folder: nothing was synchronized, so that no image is forgotten by mistake.');
    }
}
