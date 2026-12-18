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

namespace App\Monitoring\Domain\Model\Comment;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * A comment the engine holds on a host or a service, as the broker stored it in the real-time database. Only
 * comments still active are modelled: a deleted one is history.
 *
 * Read-only: a comment is added and deleted through engine commands, never written to the database here.
 *
 * @extends AggregateRoot<CommentId>
 */
final class Comment extends AggregateRoot
{
    /**
     * @param int $internalId the id the engine gave the comment, which its delete command takes
     * @param string|null $text as stored: comments written by the engine or by other tools may hold anything
     */
    public function __construct(
        CommentId $id,
        public readonly int $internalId,
        public readonly MonitoredResource $resource,
        public readonly ?string $author,
        public readonly ?string $text,
        public readonly \DateTimeImmutable $entryTime,
        public readonly bool $persistent,
        public readonly ?CommentEntryTypeEnum $entryType,
    ) {
        Assert::positiveInteger($internalId);

        parent::__construct($id);
    }

    public function isOnHost(): bool
    {
        return $this->resource->isHost();
    }
}
