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

namespace App\AiConfiguration\Domain\Event;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\Shared\Domain\Event\DeliveredAfterCommitInterface;
use App\Shared\Domain\Event\EventInterface;
use App\Shared\Domain\Logging\Attribute\Sensitive;
use Webmozart\Assert\Assert;

/**
 * Deferred because a vault purge cannot be rolled back: it must only happen once the change that
 * stops referencing the entry is committed. A failed purge is only logged: an orphan entry is
 * harmless.
 */
final readonly class AiProviderVaultPurgeRequested implements DeliveredAfterCommitInterface, EventInterface
{
    /**
     * @param StoredApiToken $token the vault reference of the entry to remove whole from the vault
     * @param AiProviderId $aiProviderId the provider the entry belonged to, for the logs
     */
    public function __construct(
        #[\SensitiveParameter]
        #[Sensitive]
        public StoredApiToken $token,
        public AiProviderId $aiProviderId,
        public \DateTimeImmutable $firedAt = new \DateTimeImmutable(),
    ) {
        Assert::true($token->isVaultReference(), 'Only the vault reference of an API token can be purged.');
    }

    public function firedAt(): \DateTimeImmutable
    {
        return $this->firedAt;
    }
}
