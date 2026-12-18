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

use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ActorScopedCriteriaTrait;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use App\Shared\Domain\Repository\SortableCriteria;
use App\Shared\Domain\Repository\SortableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Narrows a listing of comments. Every text filter keeps the comments whose value contains it.
 */
final class CommentCriteria implements PaginableCriteria, SortableCriteria
{
    use PaginableCriteriaTrait;
    use SortableCriteriaTrait;
    use ActorScopedCriteriaTrait;

    private ?string $search = null;

    private ?string $hostName = null;

    private ?string $serviceName = null;

    private ?string $author = null;

    private ?string $text = null;

    private ?MonitoredResourceTypeEnum $resourceType = null;

    private ?bool $persistent = null;

    /**
     * Matches the comments whose host name, service name, author or text contains the value.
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

    public function withCommentText(string $text): self
    {
        return $this->withText('text', $text);
    }

    public function getCommentText(): ?string
    {
        return $this->text;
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

    public function withPersistent(bool $persistent): self
    {
        $new = clone $this;
        $new->persistent = $persistent;

        return $new;
    }

    public function getPersistent(): ?bool
    {
        return $this->persistent;
    }

    /**
     * The sortable fields exposed by the API, mapped to the column of the listing query they sort on.
     *
     * @return array<string, string>
     */
    public function getFieldMapping(): array
    {
        return [
            'entry_time' => 'c.entry_time',
            'host_name' => 'h.name',
            'service_name' => 's.display_name',
            'author' => 'c.author',
        ];
    }

    /**
     * @param 'search'|'hostName'|'serviceName'|'author'|'text' $property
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
