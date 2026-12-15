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

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\AiConfiguration\Domain\Repository\Criteria\AiProviderCriteria;
use App\Shared\Domain\Aggregate\AggregateRoot;

final class FakeAiProviderRepository implements AiProviderRepository
{
    /** @var array<int, AiProvider> */
    public array $aiProviders = [];

    /** thrown by the next add() or update(), like a conflict detected by the database */
    public ?\Throwable $writeFailure = null;

    /** @var list<int> the ids read with getByIdForUpdate() */
    public array $lockedIds = [];

    public bool $activatedWasLocked = false;

    /** @var list<string> the reads in the order they happened, such as 'getByIdForUpdate:3' or 'countAll': one entry per call, plain or locking */
    public array $reads = [];

    private int $nextId = 1;

    public function getById(AiProviderId $id): AiProvider
    {
        $this->reads[] = 'getById:' . $id->value;

        return $this->lookUp($id);
    }

    public function getByIdForUpdate(AiProviderId $id): AiProvider
    {
        $this->lockedIds[] = $id->value;
        $this->reads[] = 'getByIdForUpdate:' . $id->value;

        return $this->lookUp($id);
    }

    public function findActivatedForUpdate(): ?AiProvider
    {
        $this->activatedWasLocked = true;
        $this->reads[] = 'findActivatedForUpdate';

        return $this->activated();
    }

    public function findOneByName(AiProviderName $name): ?AiProvider
    {
        $this->reads[] = 'findOneByName';

        foreach ($this->aiProviders as $aiProvider) {
            if ($aiProvider->name()->value === $name->value) {
                return $aiProvider;
            }
        }

        return null;
    }

    public function findActivated(): ?AiProvider
    {
        $this->reads[] = 'findActivated';

        return $this->activated();
    }

    public function findAll(?AiProviderCriteria $criteria): \IteratorAggregate&\Countable
    {
        $this->reads[] = 'findAll';

        return new \ArrayObject(array_values($this->aiProviders));
    }

    public function countAll(): int
    {
        $this->reads[] = 'countAll';

        return \count($this->aiProviders);
    }

    public function add(AiProvider $aiProvider): void
    {
        $this->failIfRequested();

        $id = $this->nextId++;

        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        $reflection->setValue($aiProvider, new AiProviderId($id));

        $this->aiProviders[$id] = $aiProvider;
    }

    public function update(AiProvider ...$aiProviders): void
    {
        $this->failIfRequested();

        foreach ($aiProviders as $aiProvider) {
            $this->aiProviders[$aiProvider->id()->value] = $aiProvider;
        }
    }

    public function delete(AiProvider $aiProvider): void
    {
        unset($this->aiProviders[$aiProvider->id()->value]);
    }

    private function activated(): ?AiProvider
    {
        foreach ($this->aiProviders as $aiProvider) {
            if ($aiProvider->isActivated()) {
                return $aiProvider;
            }
        }

        return null;
    }

    private function lookUp(AiProviderId $id): AiProvider
    {
        return $this->aiProviders[$id->value]
            ?? throw new AiProviderNotFoundException(['id' => $id->value]);
    }

    private function failIfRequested(): void
    {
        if ($this->writeFailure instanceof \Throwable) {
            $failure = $this->writeFailure;
            $this->writeFailure = null;

            throw $failure;
        }
    }
}
