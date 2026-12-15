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

use App\AiConfiguration\Application\AiProviderVaultPurgerInterface;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\Shared\Application\Vault\VaultCredentialWriter;
use App\Shared\Domain\Vault\VaultPathEnum;
use App\Shared\Domain\VaultInterface;
use App\Shared\Infrastructure\Logging\ExceptionFormatter;
use Psr\Log\LoggerInterface;

/**
 * Removes the vault entry of an AI provider API token, best effort: a failure only leaves an orphan
 * entry, so it is logged, with the entry when known, and never fails the caller. Logged as an error
 * (the web log drops a warning unless an error follows).
 */
final readonly class LoggingAiProviderVaultPurger implements AiProviderVaultPurgerInterface
{
    public function __construct(
        private VaultInterface $vault,
        private VaultCredentialWriter $vaultCredentialWriter,
        private LoggerInterface $logger,
    ) {
    }

    public function purge(#[\SensitiveParameter] StoredApiToken $token, AiProviderId $aiProviderId): void
    {
        $uuid = $this->vault->extractUuid($token->value);
        if ($uuid === null || ! VaultEntryUuid::isValid($uuid)) {
            $this->logger->error('The vault reference of an AI provider API token names no entry: nothing removed.', [
                'ai_provider_id' => $aiProviderId->value,
                'vault_path' => VaultPathEnum::AiProviders->value,
                'reason' => $uuid === null ? 'no uuid in the reference' : 'malformed uuid',
            ]);

            return;
        }

        try {
            $this->vaultCredentialWriter->delete(VaultPathEnum::AiProviders, $uuid);
        } catch (\Throwable $exception) {
            $this->logger->error('An AI provider API token could not be removed from the vault: its entry is left behind.', [
                'vault_path' => VaultPathEnum::AiProviders->value,
                'vault_entry' => $uuid,
                'ai_provider_id' => $aiProviderId->value,
                'exception' => ExceptionFormatter::format($exception),
            ]);
        }
    }
}
