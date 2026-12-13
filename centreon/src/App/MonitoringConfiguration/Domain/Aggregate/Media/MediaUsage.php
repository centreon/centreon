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

namespace App\MonitoringConfiguration\Domain\Aggregate\Media;

use Webmozart\Assert\Assert;

/**
 * How many objects of each kind reference a media, hosts and host templates counted together.
 */
final readonly class MediaUsage
{
    /** @var array<value-of<MediaUsageKindEnum>, int> */
    private array $counts;

    /**
     * @param array<value-of<MediaUsageKindEnum>, int> $counts the kinds left out count zero
     */
    public function __construct(array $counts = [])
    {
        $all = [];
        foreach (MediaUsageKindEnum::cases() as $kind) {
            $count = $counts[$kind->value] ?? 0;
            Assert::greaterThanEq($count, 0);
            $all[$kind->value] = $count;
        }
        Assert::isEmpty(array_diff_key($counts, $all), 'Unknown usage kind.');

        $this->counts = $all;
    }

    public function count(MediaUsageKindEnum $kind): int
    {
        return $this->counts[$kind->value];
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    public function add(self $other): self
    {
        $sum = [];
        foreach (MediaUsageKindEnum::cases() as $kind) {
            $sum[$kind->value] = $this->count($kind) + $other->count($kind);
        }

        return new self($sum);
    }
}
