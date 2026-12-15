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

namespace App\AiConfiguration\Domain\Exception;

/**
 * The vault entry of an AI provider API token can be read but its value is not a token: empty, too
 * long, or itself a vault reference. The message is constant, so that the value is never echoed.
 */
final class VaultEntryHoldsNoValidTokenException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The vault entry of this AI provider holds no valid API token: set a new API token on that provider, or delete it, then run the command again.');
    }
}
