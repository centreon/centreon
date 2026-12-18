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
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Service\EngineCommandSenderInterface;
use App\Shared\Domain\Collection;

/**
 * Records the commands instead of sending them, so tests can assert what would have been sent.
 */
final class EngineCommandSenderSpy implements EngineCommandSenderInterface
{
    /** @var list<array{resources: list<MonitoredResource>, author: string, text: string, persistent: bool}> */
    public array $addedComments = [];

    /** @var list<list<Comment>> the comments of each deleteComments() call */
    public array $deletedComments = [];

    /** thrown by every call when set, before anything is recorded */
    public ?\Throwable $exception = null;

    public function addComments(Collection $resources, string $author, CommentText $text, bool $persistent): void
    {
        if ($this->exception instanceof \Throwable) {
            throw $this->exception;
        }

        $this->addedComments[] = [
            'resources' => array_values($resources->toArray()),
            'author' => $author,
            'text' => $text->value,
            'persistent' => $persistent,
        ];
    }

    public function deleteComments(Collection $comments): void
    {
        if ($this->exception instanceof \Throwable) {
            throw $this->exception;
        }

        $this->deletedComments[] = array_values($comments->toArray());
    }
}
