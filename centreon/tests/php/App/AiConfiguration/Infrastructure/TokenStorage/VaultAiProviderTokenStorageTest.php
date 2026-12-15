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

namespace Tests\App\AiConfiguration\Infrastructure\TokenStorage;

use App\AiConfiguration\Domain\Aggregate\AiProvider\ApiToken;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Infrastructure\TokenStorage\UnparsableVaultReferenceException;
use App\AiConfiguration\Infrastructure\TokenStorage\VaultAiProviderTokenStorage;
use App\Shared\Application\Vault\VaultCredentialWriter;
use PHPUnit\Framework\TestCase;
use Tests\App\Shared\Double\FakeVault;

final class VaultAiProviderTokenStorageTest extends TestCase
{
    private const STORED_TOKEN = 'secret::vault::configuration/aiProviders/11111111-1111-4111-8111-111111111111::_AI_API_TOKEN';

    private FakeVault $vault;

    private VaultAiProviderTokenStorage $storage;

    protected function setUp(): void
    {
        $this->vault = new FakeVault();
        $this->storage = new VaultAiProviderTokenStorage(
            $this->vault,
            new VaultCredentialWriter($this->vault),
        );
    }

    public function testTheTokenStaysInPlaintextWhenTheVaultIsDisabled(): void
    {
        $this->vault->vaultEnabled = false;

        $stored = $this->storage->persist(new ApiToken('a-token'));

        self::assertSame('a-token', $stored->value);
        self::assertFalse($stored->isVaultReference());
        self::assertSame([], $this->vault->writeManyCalls);
    }

    public function testTheTokenIsWrittenToTheVault(): void
    {
        $stored = $this->storage->persist(new ApiToken('a-token'));

        self::assertTrue($stored->isVaultReference());
        self::assertSame('secret::vault::configuration/aiProviders/new-uuid::_AI_API_TOKEN', $stored->value);
        self::assertSame(
            [['customPath' => 'configuration/aiProviders', 'secrets' => ['_AI_API_TOKEN' => 'a-token'], 'uuid' => null, 'deletes' => []]],
            $this->vault->writeManyCalls
        );
    }

    public function testEachTokenGetsAnEntryOfItsOwn(): void
    {
        // the entry of the token in use is never rewritten: it stays valid until the new one is saved
        $this->storage->persist(new ApiToken('b-token'));

        self::assertNull($this->vault->writeManyCalls[0]['uuid']);
        self::assertSame(['_AI_API_TOKEN' => 'b-token'], $this->vault->writeManyCalls[0]['secrets']);
    }

    public function testAWriteFailurePropagates(): void
    {
        $this->vault->writeThrows = true;

        $this->expectException(\RuntimeException::class);

        $this->storage->persist(new ApiToken('a-token'));
    }

    public function testRemovingAPlaintextTokenLeavesTheVaultAlone(): void
    {
        $this->storage->remove(new StoredApiToken('a-token'));

        self::assertSame([], $this->vault->deleteCalls);
    }

    public function testRemovingAStoredTokenDeletesItsEntry(): void
    {
        $this->storage->remove(new StoredApiToken(self::STORED_TOKEN));

        self::assertSame([['customPath' => 'configuration/aiProviders', 'uuid' => '11111111-1111-4111-8111-111111111111']], $this->vault->deleteCalls);
    }

    public function testARemovalFailurePropagates(): void
    {
        $this->vault->deleteThrows = true;

        $this->expectException(\RuntimeException::class);

        $this->storage->remove(new StoredApiToken(self::STORED_TOKEN));
    }

    public function testAnEntryThatCanNotBeFoundIsReported(): void
    {
        $this->vault->extractedUuids[self::STORED_TOKEN] = null;

        $this->expectException(UnparsableVaultReferenceException::class);

        $this->storage->remove(new StoredApiToken(self::STORED_TOKEN));
    }

    public function testAnEntryThatIsNotAUuidIsNeverSentToTheVault(): void
    {
        $reference = 'secret::vault::configuration/aiProviders/../::_AI_API_TOKEN';
        $this->vault->extractedUuids[$reference] = '..';

        try {
            $this->storage->remove(new StoredApiToken($reference));
            self::fail('A path that is not an entry must not be deleted.');
        } catch (UnparsableVaultReferenceException) {
        }

        self::assertSame([], $this->vault->deleteCalls);
    }
}
