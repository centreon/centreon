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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\HostTemplateNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostTemplateCriteria;
use App\Shared\Domain\Collection;

interface HostTemplateRepository
{
    /**
     * @return \IteratorAggregate<int, HostTemplate>&\Countable
     */
    public function findAll(HostTemplateCriteria $criteria): \IteratorAggregate&\Countable;

    /**
     * Every requested id's name, for bulk display purposes (e.g. a sibling aggregate that only
     * references a host template by id). An id absent from the result no longer exists.
     *
     * @param Collection<HostTemplateId> $ids
     *
     * @return Collection<HostTemplateName> indexed by host template id
     */
    public function findNamesByIds(Collection $ids): Collection;

    /**
     * The names exactly as stored, for display. Never returns a host; a host template without a name is absent. Not
     * scoped by ACL.
     *
     * @param Collection<HostTemplateId> $ids
     *
     * @return array<int, string> indexed by id
     */
    public function findStoredNamesByIds(Collection $ids): array;

    /**
     * Every requested host's icon inherited from its template chain, resolved like legacy
     * getMyHostExtendedInfoImage(): templates are walked depth-first by relation order and the
     * first icon found wins. The host's own icon is ignored. A host with no inherited icon is
     * absent from the result.
     *
     * @param Collection<HostId> $hostIds
     *
     * @return Collection<MediaId> indexed by host id
     */
    public function findInheritedIconIds(Collection $hostIds): Collection;

    /**
     * Every requested host template's icon inherited from its own template chain, resolved like
     * {@see findInheritedIconIds()}: the template's own icon is ignored. A template with no inherited
     * icon is absent from the result.
     *
     * @param Collection<HostTemplateId> $templateIds
     *
     * @return Collection<MediaId> indexed by host template id
     */
    public function findTemplatesInheritedIconIds(Collection $templateIds): Collection;

    /**
     * How many service templates each requested host template is directly linked to
     * (host_service_relation), its parents' links left out.
     *
     * @param Collection<HostTemplateId> $templateIds
     *
     * @return array<int, int> the count indexed by host template id, every requested id included
     */
    public function countLinkedServiceTemplates(Collection $templateIds): array;

    /**
     * The full multi-level inheritance line of the given direct templates, with what a host inherits
     * from each (its own macros, its check command, the check commands of its linked service
     * templates): each direct template (in the given order) followed by its own ancestors,
     * depth-first by relation `order`, nearest to the host first, each template appearing once (its
     * nearest position). Only active templates are kept, at every level, like legacy
     * getTemplateChain(); an id that is not an active host template is skipped.
     *
     * Partially hydrated: alias, lock state and icon are left at their defaults.
     *
     * @param Collection<HostTemplateId> $directTemplateIds the host's (or template's) direct templates, in order
     *
     * @return Collection<HostTemplate>
     */
    public function findInheritanceLine(Collection $directTemplateIds): Collection;

    /**
     * The service templates the given host templates provide: the ones linked to the templates
     * themselves, and to their ancestors (the whole inheritance chain, active or not).
     *
     * @param Collection<HostTemplateId> $templateIds
     *
     * @return list<int> service template ids
     */
    public function findServiceTemplateIds(Collection $templateIds): array;

    /**
     * The host templates of the Monitoring Connectors, and every template inheriting from them.
     * Empty when the plugin pack manager module, which provides the Monitoring Connectors, is not
     * installed.
     *
     * @param list<string> $excludedConnectorSlugs the Monitoring Connectors whose templates are left out
     *
     * @return Collection<HostTemplateId>
     */
    public function findMonitoringConnectorTemplateIds(array $excludedConnectorSlugs): Collection;

    /**
     * The host templates inheriting from the given one, directly or through other templates, active
     * or not. The given id is part of the result only when an inheritance loop runs through it.
     *
     * @return Collection<HostTemplateId>
     */
    public function findDescendantIds(HostTemplateId $id): Collection;

    /**
     * Null when the id is unknown or is a host; never ACL-filtered.
     */
    public function findOne(HostTemplateId $id): ?HostTemplate;

    /**
     * @param ?HostTemplateId $excluding the template being renamed, whose own name does not count
     */
    public function isNameUsedByHostOrTemplate(HostTemplateName $name, ?HostTemplateId $excluding = null): bool;

    /**
     * Persists a new template, active and unlocked, with its relations and macros, and gives it its id.
     */
    public function add(HostTemplate $hostTemplate): void;

    /**
     * Saves its own columns, extended information and severity; never activation, lock, relations or macros.
     */
    public function update(HostTemplate $hostTemplate): void;

    /**
     * Replaces the parents (in order), the categories (the severity is left alone), the contacts, the
     * contact groups and every linked service template row of the template.
     */
    public function replaceRelations(HostTemplate $hostTemplate): void;

    /**
     * Writes the template's own macros in place: a stored macro keeps its id, a new one is inserted, a
     * stored one no longer listed is deleted. Only the template's own rows are touched.
     */
    public function replaceMacros(HostTemplate $hostTemplate): void;

    /**
     * Every inheritance edge between two templates, active or not, in one query.
     *
     * @return array<int, list<int>> template id => its parent template ids
     */
    public function findTemplateParentIds(): array;

    /**
     * Persists $copy (name, SNMP community, re-minted password macros) and copies everything else from $sourceId.
     *
     * @throws HostTemplateNotFoundException when $sourceId is no longer a host template
     */
    public function addCopyOf(HostTemplate $copy, HostTemplateId $sourceId): void;

    /**
     * The pollers of every enabled host inheriting the template, directly or not.
     *
     * @return Collection<PollerId>
     */
    public function findPollerIdsOfInheritingHosts(HostTemplateId $id): Collection;

    /**
     * Deletes the template and any host dependency it leaves empty.
     */
    public function remove(HostTemplate $hostTemplate): void;
}
