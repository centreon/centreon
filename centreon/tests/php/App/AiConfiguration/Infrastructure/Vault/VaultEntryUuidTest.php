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

namespace Tests\App\AiConfiguration\Infrastructure\Vault;

use App\AiConfiguration\Infrastructure\Vault\VaultEntryUuid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Utility\UUIDGenerator;

final class VaultEntryUuidTest extends TestCase
{
    public function testAUuidIsAccepted(): void
    {
        self::assertTrue(VaultEntryUuid::isValid('11111111-1111-4111-8111-111111111111'));
    }

    public function testAUuidFromTheGeneratorOfTheVaultWriterIsAccepted(): void
    {
        self::assertTrue(VaultEntryUuid::isValid((new UUIDGenerator())->generateV4()));
    }

    #[DataProvider('notUuids')]
    public function testAnythingElseIsRejected(string $value): void
    {
        self::assertFalse(VaultEntryUuid::isValid($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notUuids(): iterable
    {
        yield 'parent directory' => ['..'];

        yield 'empty' => [''];

        yield 'path' => ['11111111-1111-4111-8111-111111111111/../x'];

        yield 'short name' => ['abc-123'];
    }
}
