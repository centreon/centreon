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

namespace Tests\App\Shared\Double;

use App\Shared\Domain\VaultInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Configurable in-memory {@see VaultInterface} test double.
 *
 * `isVaultPath()` uses the real prefix check. `resolve()` and `writeMany()`/`write()` are driven
 * by the public maps/flags below so tests can exercise the happy path and the failure path, and
 * assert exactly what was sent to the vault.
 */
final class FakeVault implements VaultInterface
{
    /** @var array<string, string> vault path => plaintext returned by resolve() */
    public array $resolved = [];

    /** @var array<string, string> credential key => `secret::` path returned by writeMany()/write() */
    public array $writtenPaths = [];

    /** @var list<array{customPath: string, secrets: array<string, string>, uuid: ?string, deletes: list<string>}> */
    public array $writeManyCalls = [];

    /** @var list<array{customPath: string, uuid: string}> */
    public array $deleteCalls = [];

    /** @var list<array{customPath: string, uuid: string, logContext: array<string, mixed>}> */
    public array $bestEffortDeleteCalls = [];

    /** @var array<string, ?string> value => UUID returned by extractUuid() */
    public array $extractedUuids = [];

    /** When set, a write to a new entry lands under a valid UUID, as with a real vault, instead of "new-uuid". */
    public bool $mintsUuids = false;

    public bool $vaultEnabled = true;

    public int $isEnabledCalls = 0;

    public bool $writeThrows = false;

    /** When set, the write with this position (1 for the first one) fails, the other ones succeed. */
    public ?int $writeThrowsOnCall = null;

    public bool $resolveThrows = false;

    public bool $deleteThrows = false;

    /** Called with the uuid when an entry is deleted, to observe the state of the world at that moment. */
    public ?\Closure $onDelete = null;

    /** When set, the delete with this position (1 for the first one) fails, the other ones succeed. */
    public ?int $deleteThrowsOnCall = null;

    public function isEnabled(string $featureFlag = 'vault'): bool
    {
        ++$this->isEnabledCalls;

        return $this->vaultEnabled;
    }

    public function read(string $path): array
    {
        return [];
    }

    public function isVaultPath(string $value): bool
    {
        return str_starts_with($value, self::VAULT_PATH_PREFIX);
    }

    public function resolve(string $value): string
    {
        if (! $this->isVaultPath($value)) {
            return $value;
        }

        if ($this->resolveThrows) {
            throw new \RuntimeException('Unable to resolve vault credential');
        }

        if (! isset($this->resolved[$value])) {
            throw new \RuntimeException(sprintf('No resolved value configured for "%s"', $value));
        }

        return $this->resolved[$value];
    }

    public function extractUuid(string $value): ?string
    {
        if (! $this->isVaultPath($value)) {
            return null;
        }

        // Unless a test maps it explicitly, the uuid is read from the reference itself
        // (`secret::<vault>::<path>/<uuid>::<key>`), like a real vault.
        if (array_key_exists($value, $this->extractedUuids)) {
            return $this->extractedUuids[$value];
        }

        return preg_match('#/([^/:]+)::[^:]+$#', $value, $matches) === 1 ? $matches[1] : null;
    }

    public function write(string $customPath, string $key, string $value, ?string $uuid = null): string
    {
        return $this->writeMany($customPath, [$key => $value], $uuid)[$key];
    }

    public function writeMany(string $customPath, array $secrets, ?string $uuid = null, array $deletes = []): array
    {
        $this->writeManyCalls[] = [
            'customPath' => $customPath,
            'secrets' => $secrets,
            'uuid' => $uuid,
            'deletes' => $deletes,
        ];

        if ($this->writeThrows || count($this->writeManyCalls) === $this->writeThrowsOnCall) {
            throw new \RuntimeException('Unable to write vault credential');
        }

        $paths = [];
        foreach (array_keys($secrets) as $key) {
            // Like a real vault, a write to an existing entry lands under that entry's uuid.
            $paths[$key] = $this->writtenPaths[$key] ?? sprintf('secret::vault::%s/%s::%s', $customPath, $uuid ?? $this->newUuid(), $key);
        }

        return $paths;
    }

    public function delete(string $customPath, string $uuid): void
    {
        $this->deleteCalls[] = [
            'customPath' => $customPath,
            'uuid' => $uuid,
        ];

        if ($this->onDelete instanceof \Closure) {
            ($this->onDelete)($uuid);
        }

        if ($this->deleteThrows || \count($this->deleteCalls) === $this->deleteThrowsOnCall) {
            throw new \RuntimeException('Unable to delete vault entry');
        }
    }

    public function deleteBestEffort(string $customPath, string $uuid, array $logContext = []): void
    {
        $this->bestEffortDeleteCalls[] = [
            'customPath' => $customPath,
            'uuid' => $uuid,
            'logContext' => $logContext,
        ];
    }

    private function newUuid(): string
    {
        return $this->mintsUuids ? (string) Uuid::v4() : 'new-uuid';
    }
}
