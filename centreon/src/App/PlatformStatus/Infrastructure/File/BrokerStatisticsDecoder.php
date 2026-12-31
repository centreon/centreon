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

namespace App\PlatformStatus\Infrastructure\File;

use App\PlatformStatus\Domain\Exception\BrokerStatisticsUnavailableException;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnection;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerConnectionStateEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerEndpoint;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerModule;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerStatistics;
use App\PlatformStatus\Domain\Model\BrokerStatistics\StatisticsFailureEnum;
use App\Shared\Domain\Collection;

/**
 * Reads the JSON a broker publishes. A poller may run an older version: some properties have two names.
 */
final readonly class BrokerStatisticsDecoder
{
    /**
     * @param array<string, BrokerDirectionEnum> $directions
     *
     * @throws BrokerStatisticsUnavailableException
     */
    public function decode(string $json, array $directions): BrokerStatistics
    {
        try {
            $statistics = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new BrokerStatisticsUnavailableException(StatisticsFailureEnum::Unreadable, $exception);
        }

        $measuredAt = \is_array($statistics) ? $this->date($statistics['now'] ?? null) : null;
        if (! \is_array($statistics) || ! $measuredAt instanceof \DateTimeImmutable) {
            throw new BrokerStatisticsUnavailableException(StatisticsFailureEnum::Unreadable);
        }

        $endpoints = [];
        $modules = [];
        foreach ($statistics as $key => $value) {
            if (! \is_array($value)) {
                continue;
            }
            if (preg_match('/^endpoint (?|\((.+)\)|(.+))$/', (string) $key, $matches) === 1) {
                $endpoints[] = $this->endpoint($matches[1], $value, $directions);
            } elseif (preg_match('#^module.*/\d+-(.+)\.so$#', (string) $key, $matches) === 1) {
                $modules[] = new BrokerModule($matches[1], ($value['state'] ?? null) === 'loaded');
            }
        }

        return new BrokerStatistics(
            version: \is_string($statistics['version'] ?? null) ? $statistics['version'] : null,
            measuredAt: $measuredAt,
            endpoints: new Collection($endpoints, BrokerEndpoint::class),
            modules: new Collection($modules, BrokerModule::class),
        );
    }

    /**
     * @param array<mixed> $values
     * @param array<string, BrokerDirectionEnum> $directions
     */
    private function endpoint(string $name, array $values, array $directions): BrokerEndpoint
    {
        $clients = [];
        foreach ($values as $key => $value) {
            if (\is_array($value) && preg_match('/^' . preg_quote($name, '/') . '-(\d+)$/', (string) $key, $matches) === 1) {
                $clients[(int) $matches[1]] = $this->connection((string) $key, $value);
            }
        }
        ksort($clients);

        $failover = $values['failover'] ?? null;
        $onePeerRetention = $values['one_peer_retention_mode'] ?? null;

        return new BrokerEndpoint(
            connection: $this->connection($name, $values),
            direction: $directions[$name] ?? null,
            isOnePeerRetention: $onePeerRetention === null ? null : $this->boolean($onePeerRetention),
            failover: \is_array($failover) && $failover !== [] ? $this->connection("{$name}-failover", $failover) : null,
            clients: new Collection(array_values($clients), BrokerConnection::class),
            peers: $this->peers($values['peers'] ?? null),
        );
    }

    /**
     * @param array<mixed> $values
     */
    private function connection(string $name, array $values): BrokerConnection
    {
        $state = $values['state'] ?? null;
        $status = $values['status'] ?? null;
        $hasQueueFile = $this->boolean($values['queue_file_enabled'] ?? $values['queue file enabled'] ?? false);

        return new BrokerConnection(
            name: $name,
            state: (\is_string($state) ? BrokerConnectionStateEnum::tryFrom($state) : null) ?? BrokerConnectionStateEnum::Unknown,
            status: \is_string($status) ? $status : '',
            eventsPerSecond: max(0.0, $this->number($values['event_processing_speed'] ?? null)),
            queuedEvents: max(0, (int) $this->number($values['queued_events'] ?? null)),
            // counted by what sends, or by what receives
            unacknowledgedEvents: max(
                0,
                (int) $this->number($values['unacknowledged_events'] ?? null),
                (int) $this->number($values['bbdo_unacknowledged_events'] ?? null),
            ),
            lastEventAt: $this->date($values['last_event_at'] ?? null),
            lastConnectionAttemptAt: $this->date($values['last_connection_attempt'] ?? null),
            lastConnectionSuccessAt: $this->date($values['last_connection_success'] ?? null),
            hasQueueFile: $hasQueueFile,
            queueFile: $hasQueueFile ? $this->path($values['queue_file_path'] ?? $values['queue file'] ?? null) : null,
            memoryFile: $this->path($values['memory_file_path'] ?? $values['memory file'] ?? null),
            readFilters: $this->filters($values['read_filters'] ?? null),
            writeFilters: $this->filters($values['write_filters'] ?? null),
        );
    }

    private function boolean(mixed $value): bool
    {
        return $value === true || $value === 'yes';
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * A broker gives -1 or 0 for what never happened.
     */
    private function date(mixed $timestamp): ?\DateTimeImmutable
    {
        $seconds = (int) $this->number($timestamp);

        return $seconds > 0 ? new \DateTimeImmutable("@{$seconds}") : null;
    }

    private function path(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? (string) preg_replace('#/{2,}#', '/', $value) : null;
    }

    /**
     * @return list<string> without the events listed twice
     */
    private function filters(mixed $value): array
    {
        return $this->list(\is_string($value) ? $value : '');
    }

    /**
     * @return list<string> from "2: 10.0.0.1:38734, 10.0.0.2:53341"
     */
    private function peers(mixed $value): array
    {
        return $this->list(\is_string($value) ? (string) preg_replace('/^\d+: ?/', '', $value) : '');
    }

    /**
     * @return list<string>
     */
    private function list(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => $item !== '')));
    }
}
