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

namespace Tests\App\AiConfiguration\Application\EventHandler;

use App\AiConfiguration\Application\EventHandler\PurgeAiProviderVaultEventHandler;
use App\AiConfiguration\Domain\Event\AiProviderVaultPurgeRequested;
use App\AiConfiguration\Domain\Model\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Model\AiProvider\StoredApiToken;
use PHPUnit\Framework\TestCase;
use Tests\App\AiConfiguration\Infrastructure\Double\SpyAiProviderVaultPurger;

final class PurgeAiProviderVaultEventHandlerTest extends TestCase
{
    public function testTheReferenceAThenCommittedChangeDroppedIsPurged(): void
    {
        $purger = new SpyAiProviderVaultPurger();

        (new PurgeAiProviderVaultEventHandler($purger))(new AiProviderVaultPurgeRequested(
            new StoredApiToken('secret::vault::configuration/aiProviders/abc-123::_AI_API_TOKEN'),
            new AiProviderId(7),
            new \DateTimeImmutable('2026-03-15 12:00:00'),
        ));

        self::assertSame(
            [['token' => 'secret::vault::configuration/aiProviders/abc-123::_AI_API_TOKEN', 'aiProviderId' => 7]],
            $purger->purges,
        );
    }
}
