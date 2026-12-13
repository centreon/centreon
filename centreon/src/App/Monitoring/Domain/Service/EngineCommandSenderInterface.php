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

namespace App\Monitoring\Domain\Service;

use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Exception\UnaddressableResourceException;
use App\Monitoring\Domain\Exception\UnwritableEngineCommandException;
use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeWindow;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Shared\Domain\Collection;

/**
 * Hands commands to the engines that monitor the resources. Sending is asynchronous: the engine applies a command
 * later, then the broker writes its effect to the real-time database. Each call sends all its commands or none.
 */
interface EngineCommandSenderInterface
{
    /**
     * @param Collection<MonitoredResource> $resources
     *
     * @throws UnaddressableResourceException when the name of a resource cannot be written in a command
     * @throws UnwritableEngineCommandException when the author cannot be written in a command
     * @throws EngineCommandsNotSentException
     */
    public function addComments(Collection $resources, string $author, CommentText $text, bool $persistent): void;

    /**
     * @param Collection<Comment> $comments
     *
     * @throws EngineCommandsNotSentException
     */
    public function deleteComments(Collection $comments): void;

    /**
     * Schedules the same downtime on each resource, through the poller that monitors it now. A host's downtime
     * covers the host only: its services are given one by one.
     *
     * @param Collection<MonitoredResource> $resources
     *
     * @throws UnaddressableResourceException when the name of a resource cannot be written in a command
     * @throws UnwritableEngineCommandException when the author cannot be written in a command
     * @throws EngineCommandsNotSentException
     */
    public function scheduleDowntimes(Collection $resources, DowntimeWindow $window, string $author, CommentText $comment): void;

    /**
     * Cancels each downtime through the engine holding it.
     *
     * @param Collection<Downtime> $downtimes each with an engine id and a poller
     *
     * @throws EngineCommandsNotSentException
     */
    public function cancelDowntimes(Collection $downtimes): void;
}
