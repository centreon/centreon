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

namespace App\Monitoring\Domain\Model\Downtime;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * A scheduled maintenance window on a host or a service, during which its alerts and notifications are suspended,
 * as the broker stored it in the real-time database. Finished and cancelled downtimes are kept as history.
 *
 * Read-only: a downtime is scheduled and cancelled through engine commands, never written to the database here.
 *
 * @extends AggregateRoot<DowntimeId>
 */
final class Downtime extends AggregateRoot
{
    /** How the recurrent downtimes cron (cron/downtimeManager.php) starts the comment of what it schedules. */
    public const RECURRENT_COMMENT_PREFIX = '[Downtime cycle #';

    /**
     * Seconds after the end of its window past which a downtime still flagged started is taken as finished: its
     * engine never reported the end, a poller down for instance, and a bounded window keeps the listing indexed.
     */
    public const STALE_AFTER = 30 * 86400;

    /**
     * @param int|null $internalId the id the engine gave the downtime, which its cancel command takes; null when
     *                             the broker stored none
     * @param MonitoredResource $resource the host or service, with the poller that monitors it now
     * @param int|null $pollerId the poller whose engine holds the downtime and gave it its engine id; null once that
     *                           poller is deleted
     * @param string|null $comment as stored: downtimes written by the engine or by other tools may hold anything
     * @param \DateTimeImmutable|null $entryTime null, as its start and end times, when the broker stored none
     * @param int $duration in seconds: for a fixed downtime the length of its window, for a flexible one how long it
     *                      runs once started
     * @param bool $fixed whether it lasts from its start time to its end time, rather than for its duration from
     *                    the moment the resource fails within that window (flexible)
     */
    public function __construct(
        DowntimeId $id,
        public readonly ?int $internalId,
        public readonly MonitoredResource $resource,
        public readonly ?int $pollerId,
        public readonly ?string $author,
        public readonly ?string $comment,
        public readonly ?\DateTimeImmutable $entryTime,
        public readonly ?\DateTimeImmutable $startTime,
        public readonly ?\DateTimeImmutable $endTime,
        public readonly ?\DateTimeImmutable $actualStartTime,
        public readonly ?\DateTimeImmutable $actualEndTime,
        public readonly ?\DateTimeImmutable $deletionTime,
        public readonly int $duration,
        public readonly bool $fixed,
        public readonly bool $started,
        public readonly bool $cancelled,
    ) {
        Assert::nullOrPositiveInteger($internalId);
        Assert::nullOrPositiveInteger($pollerId);
        Assert::greaterThanEq($duration, 0);

        parent::__construct($id);
    }

    /**
     * The status the downtime has at $now. The repository filters on the same rules in SQL: keep both in step.
     */
    public function statusAt(\DateTimeImmutable $now): DowntimeStatusEnum
    {
        if ($this->cancelled) {
            return DowntimeStatusEnum::Cancelled;
        }

        if ($this->actualEndTime instanceof \DateTimeImmutable || $this->deletionTime instanceof \DateTimeImmutable) {
            return DowntimeStatusEnum::Finished;
        }

        // A downtime without end time has no window left: it reads as finished.
        $end = $this->endTime?->getTimestamp();
        if ($this->started) {
            return $end !== null && $end > $now->getTimestamp() - self::STALE_AFTER
                ? DowntimeStatusEnum::InProgress
                : DowntimeStatusEnum::Finished;
        }

        // A window that closed before the downtime started will never be entered.
        return $end !== null && $end > $now->getTimestamp() ? DowntimeStatusEnum::Scheduled : DowntimeStatusEnum::Finished;
    }

    /**
     * Why the downtime cannot be cancelled at $now, or null when it can. Only an active downtime can be cancelled,
     * and only through the engine holding it: once its poller is deleted, its engine id, unique only on that poller,
     * could address another downtime on any other one.
     */
    public function cancellationRefusalAt(\DateTimeImmutable $now): ?DowntimeCancellationRefusalEnum
    {
        return match (true) {
            ! $this->statusAt($now)->isActive() => DowntimeCancellationRefusalEnum::Over,
            $this->pollerId === null => DowntimeCancellationRefusalEnum::PollerDeleted,
            $this->internalId === null => DowntimeCancellationRefusalEnum::NoEngineId,
            default => null,
        };
    }

    public function isCancellableAt(\DateTimeImmutable $now): bool
    {
        return ! $this->cancellationRefusalAt($now) instanceof DowntimeCancellationRefusalEnum;
    }

    /**
     * Whether a recurrent downtime (Monitoring > Downtimes > Recurrent downtimes) scheduled it.
     */
    public function isRecurrent(): bool
    {
        return $this->comment !== null && str_starts_with($this->comment, self::RECURRENT_COMMENT_PREFIX);
    }

    public function isOnHost(): bool
    {
        return $this->resource->isHost();
    }
}
