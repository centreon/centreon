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

namespace App\Performance\Domain\Model;

use Webmozart\Assert\Assert;

/**
 * The hard states of one service over a time window, as consecutive segments. Before the first state known in
 * the window, and after now, there is no segment: the status is not known there.
 */
final readonly class StatusHistory
{
    /**
     * @param list<StatusSegment> $segments ordered, not overlapping
     */
    private function __construct(
        public GraphService $service,
        public array $segments,
    ) {
    }

    /**
     * Cuts the changes into segments: a change to the state already held does not start a new segment, and a change
     * at the very start of the window replaces the state before it.
     *
     * @param ServiceStatusEnum|null $initial the last state before the window, if any
     * @param list<array{int, ServiceStatusEnum}> $changes timestamps and states inside the window, in time order
     */
    public static function fromChanges(
        GraphService $service,
        ?ServiceStatusEnum $initial,
        array $changes,
        TimeWindow $window,
        \DateTimeImmutable $now,
    ): self {
        $start = $window->start->getTimestamp();
        // the current state lasts until now, not until the end of a window that runs into the future
        $end = min($window->end->getTimestamp(), $now->getTimestamp());

        $segments = [];
        $current = $initial;
        $from = $start;
        $previousTime = null;
        foreach ($changes as [$time, $status]) {
            Assert::true($previousTime === null || $time >= $previousTime, 'The changes of a status history come in time order.');
            $previousTime = $time;
            if ($time >= $end) {
                break;
            }
            if ($time > $from && $current !== null && $current !== $status) {
                $segments[] = self::segment($current, $from, $time);
                $from = $time;
            } elseif ($current === null) {
                // the first known state: the history starts there, not at the start of the window
                $from = max($from, $time);
            }
            $current = $status;
        }

        if ($current !== null && $from < $end) {
            $segments[] = self::segment($current, $from, $end);
        }

        return new self($service, $segments);
    }

    private static function segment(ServiceStatusEnum $status, int $start, int $end): StatusSegment
    {
        return new StatusSegment(
            $status,
            new \DateTimeImmutable('@' . $start),
            new \DateTimeImmutable('@' . $end),
        );
    }
}
