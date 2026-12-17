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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphTemplateCriteria;
use App\MonitoringConfiguration\Domain\Repository\GraphTemplateRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

/**
 * findAll() answers the preset $result; the other reads and the writes work on $templates. Names are compared
 * case-insensitively, as the database collation does.
 */
final class FakeGraphTemplateRepository implements GraphTemplateRepository
{
    /** the criteria received by the last findAll() call */
    public ?GraphTemplateCriteria $receivedCriteria = null;

    /** @var \IteratorAggregate<int, GraphTemplate>&\Countable */
    public \IteratorAggregate&\Countable $result;

    /** @var array<int, string> names indexed by graph template id, what findNamesByIds() knows */
    public array $names = [];

    /** @var array<int, GraphTemplate> indexed by id */
    public array $templates = [];

    /** @var array<int, GraphTemplateUsage> indexed by id; an id absent is used by nothing */
    public array $usages = [];

    /** @var array<int, int> copy id => original id */
    public array $copiedFrom = [];

    /** @var list<?int> the new default of each change of the default, null when withdrawn before an add */
    public array $withdrawals = [];

    /** @var ?\Closure(): void run by delete() before it deletes, to change the templates meanwhile */
    public ?\Closure $beforeDelete = null;

    private int $nextId = 1;

    public function __construct()
    {
        $this->result = new Collection([], GraphTemplate::class);
    }

    /**
     * Stores a template as it would be read back, under the given id or the next free one.
     */
    public function store(GraphTemplate $template): GraphTemplate
    {
        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        if ($reflection->getValue($template) instanceof GraphTemplateId) {
            $this->nextId = max($this->nextId, $template->id()->value + 1);
        } else {
            $reflection->setValue($template, new GraphTemplateId($this->nextId++));
        }
        $this->templates[$template->id()->value] = $template;

        return $template;
    }

    public function findAll(?GraphTemplateCriteria $criteria = null): \IteratorAggregate&\Countable
    {
        $this->receivedCriteria = $criteria;

        return $this->result;
    }

    public function findNamesByIds(Collection $ids): Collection
    {
        $names = [];
        foreach ($ids as $id) {
            if (isset($this->names[$id->value])) {
                $names[$id->value] = new GraphTemplateName($this->names[$id->value]);
            }
        }

        return new Collection($names, GraphTemplateName::class);
    }

    public function getById(GraphTemplateId $id): GraphTemplate
    {
        return $this->templates[$id->value] ?? throw new GraphTemplateNotFoundException($id->value);
    }

    public function findByIds(Collection $ids): Collection
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->templates[$id->value])) {
                $found[] = $this->templates[$id->value];
            }
        }

        return new Collection($found, GraphTemplate::class);
    }

    public function findUsages(Collection $ids): Collection
    {
        $usages = [];
        foreach ($ids as $id) {
            $usages[$id->value] = $this->usages[$id->value] ?? new GraphTemplateUsage();
        }

        return new Collection($usages, GraphTemplateUsage::class);
    }

    public function isNameUsed(GraphTemplateName $name, ?GraphTemplateId $excludingId = null): bool
    {
        foreach ($this->templates as $id => $template) {
            if ($id !== $excludingId?->value && mb_strtolower($template->name->value) === mb_strtolower($name->value)) {
                return true;
            }
        }

        return false;
    }

    public function withdrawDefault(): void
    {
        $this->withdrawals[] = null;
        $this->withdrawAll();
    }

    public function makeDefault(GraphTemplateId $id): void
    {
        $newDefault = $this->getById($id);
        $this->withdrawals[] = $id->value;
        $this->withdrawAll();
        $this->templates[$id->value] = $newDefault->makeDefault();
    }

    public function add(GraphTemplate $template): void
    {
        $this->store($template);
    }

    public function addCopy(GraphTemplate $copy, GraphTemplateId $originalId): void
    {
        $this->getById($originalId);
        $this->store($copy);
        $this->copiedFrom[$copy->id()->value] = $originalId->value;
    }

    public function update(GraphTemplate $template, GraphTemplate $original): void
    {
        // the stored default flag is kept, as the database does
        $stored = $this->getById($template->id());
        $this->templates[$template->id()->value] = $stored->isDefault ? $template->makeDefault() : $this->withoutDefault($template);
    }

    public function delete(GraphTemplate $template): bool
    {
        if ($this->beforeDelete instanceof \Closure) {
            ($this->beforeDelete)();
        }
        // nothing deleted when it is gone or the default, as the database does
        $stored = $this->templates[$template->id()->value] ?? null;
        if (! $stored instanceof GraphTemplate || $stored->isDefault) {
            return false;
        }
        unset($this->templates[$template->id()->value]);

        return true;
    }

    private function withdrawAll(): void
    {
        foreach ($this->templates as $id => $template) {
            if ($template->isDefault) {
                $this->templates[$id] = $this->withoutDefault($template);
            }
        }
    }

    private function withoutDefault(GraphTemplate $template): GraphTemplate
    {
        return new GraphTemplate($template->id(), $template->name, $template->base, $template->minimumValue, false, $template->comment);
    }
}
