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

namespace App\AiConfiguration\Infrastructure\Vault;

use Symfony\Component\Uid\Uuid;

/**
 * The uuid of a vault entry, read from a stored reference, ends up in the path of a vault request:
 * only a real UUID may, never something like `..` that a tampered reference could carry.
 */
final readonly class VaultEntryUuid
{
    public static function isValid(string $uuid): bool
    {
        return Uuid::isValid($uuid);
    }
}
