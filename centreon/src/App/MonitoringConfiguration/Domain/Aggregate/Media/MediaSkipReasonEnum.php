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
 * Why a synchronization left a file found on disk unregistered.
 */
enum MediaSkipReasonEnum: string
{
    /** Its directory has a name no folder may have. */
    case UnsupportedFolderName = 'unsupported_folder_name';

    /** Its name is not one an upload would give: other characters, or not a PNG, JPEG, GIF or SVG extension. */
    case UnsupportedFileName = 'unsupported_file_name';

    case TooLarge = 'too_large';
    case Unreadable = 'unreadable';

    /** Its content is not a valid image of its extension. */
    case InvalidContent = 'invalid_content';

    /** Its SVG content was sanitized, but could not be written back. */
    case Unwritable = 'unwritable';
}
