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

namespace App\AiConfiguration\Application;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;

/**
 * Removes the vault entry of an AI provider API token no configuration references, best effort: a
 * failure leaves an orphan entry, which the implementation logs, and never fails the caller.
 */
interface AiProviderVaultPurgerInterface
{
    /**
     * The entry is deleted whole: a token has an entry of its own.
     *
     * @param StoredApiToken $token a vault reference
     */
    public function purge(#[\SensitiveParameter] StoredApiToken $token, AiProviderId $aiProviderId): void;
}
