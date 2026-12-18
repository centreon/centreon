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

namespace Tests\App\Monitoring\Infrastructure\Double;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Repository\CommentRepository;
use App\Monitoring\Domain\Repository\Criteria\CommentCriteria;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final class FakeCommentRepository implements CommentRepository
{
    /** @var list<ActingUser> the actor of each findOne() call, in order */
    public array $actors = [];

    /** @var array<int, Comment> the active comments findOne() and findAll() know, indexed by id */
    private array $stored = [];

    /** @var array<int, true> the ids of stored comments hidden from an actor whose access is restricted */
    private array $outOfRestrictedScope = [];

    public function add(Comment $comment, bool $inRestrictedScope = true): void
    {
        $this->stored[$comment->id()->value] = $comment;
        if (! $inRestrictedScope) {
            $this->outOfRestrictedScope[$comment->id()->value] = true;
        }
    }

    /**
     * Every stored comment, whatever the criteria: it ignores the restricted scope too. The listing's filters and
     * scope are SQL, pinned by the repository's integration test.
     */
    public function findAll(CommentCriteria $criteria): \IteratorAggregate&\Countable
    {
        return new Collection(array_values($this->stored), Comment::class);
    }

    public function findOne(CommentId $id, ActingUser $actor): ?Comment
    {
        $this->actors[] = $actor;
        if (! $actor->hasUnrestrictedResourceAccess() && isset($this->outOfRestrictedScope[$id->value])) {
            return null;
        }

        return $this->stored[$id->value] ?? null;
    }
}
