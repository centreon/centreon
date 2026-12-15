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

namespace Tests\App\AiConfiguration\Infrastructure\Double;

use App\AiConfiguration\Application\AiProviderVaultPurgerInterface;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;

final class SpyAiProviderVaultPurger implements AiProviderVaultPurgerInterface
{
    /** @var list<array{token: string, aiProviderId: int}> */
    public array $purges = [];

    public function purge(StoredApiToken $token, AiProviderId $aiProviderId): void
    {
        $this->purges[] = ['token' => $token->value, 'aiProviderId' => $aiProviderId->value];
    }
}
