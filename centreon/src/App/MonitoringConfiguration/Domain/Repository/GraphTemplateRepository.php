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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplateUsage;
use App\MonitoringConfiguration\Domain\Exception\GraphTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphTemplateCriteria;
use App\Shared\Domain\Collection;

/**
 * A stored template without a name is left out of every read, as if it did not exist.
 */
interface GraphTemplateRepository
{
    /**
     * Ordered by the criteria's sort, then by id; only the page its pagination asks for, if any.
     *
     * @return \IteratorAggregate<int, GraphTemplate>&\Countable
     */
    public function findAll(?GraphTemplateCriteria $criteria = null): \IteratorAggregate&\Countable;

    /**
     * An id absent from the result does not exist, or has no name.
     *
     * @param Collection<GraphTemplateId> $ids
     *
     * @return Collection<GraphTemplateName> indexed by graph template id
     */
    public function findNamesByIds(Collection $ids): Collection;

    /**
     * @throws GraphTemplateNotFoundException
     */
    public function getById(GraphTemplateId $id): GraphTemplate;

    /**
     * The templates among the given ids, in no particular order; an unknown id is left out.
     *
     * @param Collection<GraphTemplateId> $ids
     *
     * @return Collection<GraphTemplate>
     */
    public function findByIds(Collection $ids): Collection;

    /**
     * @param Collection<GraphTemplateId> $ids
     *
     * @return Collection<GraphTemplateUsage> indexed by graph template id, one entry per given id
     */
    public function findUsages(Collection $ids): Collection;

    /**
     * Whether another template has this name, compared as the database collation does, whether legacy stored it
     * HTML-encoded or not.
     */
    public function isNameUsed(GraphTemplateName $name, ?GraphTemplateId $excludingId = null): bool;

    /**
     * Withdraws every current default, before a new template is stored as the default. The rows it changes stay
     * locked until the end of the transaction, so that two concurrent changes of the default cannot both keep theirs.
     */
    public function withdrawDefault(): void;

    /**
     * Makes a stored template the default in place of every current one, in a single change.
     *
     * @throws GraphTemplateNotFoundException
     */
    public function makeDefault(GraphTemplateId $id): void;

    /**
     * Stores a new template and gives it its id. The settings the API does not expose take the values of the
     * installed templates.
     */
    public function add(GraphTemplate $template): void;

    /**
     * Stores the copy of a template and gives it its id: every setting but the name and the default flag is copied
     * from the original.
     *
     * @throws GraphTemplateNotFoundException
     */
    public function addCopy(GraphTemplate $copy, GraphTemplateId $originalId): void;

    /**
     * Writes the exposed settings of a stored template that differ from the template as read; the others are left
     * as they are. The default flag is left as stored, as it may have changed since the template was read: see
     * {@see makeDefault()}.
     *
     * @param GraphTemplate $original the template as read, before its change
     */
    public function update(GraphTemplate $template, GraphTemplate $original): void;

    /**
     * Deletes the template unless it is the default one, checked as it is deleted: the services, meta services and
     * commands using it fall back to the default one.
     *
     * @return bool whether it was deleted
     */
    public function delete(GraphTemplate $template): bool;
}
