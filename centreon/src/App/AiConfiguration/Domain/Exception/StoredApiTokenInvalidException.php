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
 * The API token stored in the database for an AI provider is a value ApiToken refuses. The message
 * is constant, so that the value is never echoed.
 */
final class StoredApiTokenInvalidException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The API token stored in the database for this AI provider is not valid: set a new API token on that provider, or delete it, then run the command again.');
    }
}
