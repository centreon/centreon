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

namespace App\Monitoring\Domain\Repository\Criteria;

use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ActorScopedCriteriaTrait;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Narrows a listing of downtimes. Every text filter keeps the downtimes whose value contains it. Without a status
 * filter, every status is listed, history included.
 */
final class DowntimeCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $search = null;

    private ?string $hostName = null;

    private ?string $serviceName = null;

    private ?string $author = null;

    private ?string $comment = null;

    private ?MonitoredResourceTypeEnum $resourceType = null;

    /** @var list<DowntimeStatusEnum> */
    private array $statuses = [];

    private ?\DateTimeImmutable $statusesAt = null;

    private ?bool $recurrent = null;

    /**
     * Matches the downtimes whose host name, service name, author or comment contains the value.
     */
    public function withSearch(string $search): self
    {
        return $this->withText('search', $search);
    }

    public function getSearch(): ?string
    {
        return $this->search;
    }

    public function withHostName(string $hostName): self
    {
        return $this->withText('hostName', $hostName);
    }

    public function getHostName(): ?string
    {
        return $this->hostName;
    }

    /**
     * Matches the service's display name: a meta service's name, not its technical `meta_<id>` description.
     */
    public function withServiceName(string $serviceName): self
    {
        return $this->withText('serviceName', $serviceName);
    }

    public function getServiceName(): ?string
    {
        return $this->serviceName;
    }

    public function withAuthor(string $author): self
    {
        return $this->withText('author', $author);
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function withComment(string $comment): self
    {
        return $this->withText('comment', $comment);
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function withResourceType(MonitoredResourceTypeEnum $resourceType): self
    {
        $new = clone $this;
        $new->resourceType = $resourceType;

        return $new;
    }

    public function getResourceType(): ?MonitoredResourceTypeEnum
    {
        return $this->resourceType;
    }

    /**
     * Keeps the downtimes in one of the statuses they have at $readAt: the time the listing is read, which the statuses
     * shown must be computed at too.
     *
     * @param non-empty-list<DowntimeStatusEnum> $statuses
     */
    public function withStatuses(array $statuses, \DateTimeImmutable $readAt): self
    {
        Assert::notEmpty($statuses);
        Assert::allIsInstanceOf($statuses, DowntimeStatusEnum::class);

        $unique = [];
        foreach ($statuses as $status) {
            $unique[$status->value] = $status;
        }

        $new = clone $this;
        $new->statuses = array_values($unique);
        $new->statusesAt = $readAt;

        return $new;
    }

    /**
     * @return list<DowntimeStatusEnum> empty for every status
     */
    public function getStatuses(): array
    {
        return $this->statuses;
    }

    /**
     * The time the statuses are read at, null without status filter.
     */
    public function getStatusesAt(): ?\DateTimeImmutable
    {
        return $this->statusesAt;
    }

    /**
     * Keeps the downtimes a recurrent downtime scheduled (true), or the others (false).
     */
    public function withRecurrent(bool $recurrent): self
    {
        $new = clone $this;
        $new->recurrent = $recurrent;

        return $new;
    }

    public function getRecurrent(): ?bool
    {
        return $this->recurrent;
    }

    /**
     * The sortable fields exposed by the API, mapped to the column of the listing query they sort on.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'start_time' => 'd.start_time',
            'end_time' => 'd.end_time',
            'entry_time' => 'd.entry_time',
            'host_name' => 'h.name',
            'service_name' => 's.display_name',
            'author' => 'd.author',
        ];
    }

    /**
     * @param 'search'|'hostName'|'serviceName'|'author'|'comment' $property
     */
    private function withText(string $property, string $value): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate value of "0"
        Assert::stringNotEmpty($value);

        $new = clone $this;
        $new->{$property} = $value;

        return $new;
    }
}
