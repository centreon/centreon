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

namespace App\PlatformStatus\Domain\Model\PollerPerformance;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * A broker, or the broker module of an engine, with all it is connected to.
 */
final readonly class ConfiguredBroker
{
    /**
     * @param Collection<ConfiguredEndpoint> $endpoints
     */
    public function __construct(
        public int $id,
        public PollerId $pollerId,
        public string $name,
        public bool $isEngineModule,
        public Collection $endpoints,
    ) {
        Assert::stringNotEmpty($name);
    }
}
