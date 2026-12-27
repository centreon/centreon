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

use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use Webmozart\Assert\Assert;

/**
 * An input or an output, as the configuration of a broker sets it.
 */
final readonly class ConfiguredEndpoint
{
    /**
     * @param string $type the short name of the type, such as `ipv4` or `unified_sql`
     * @param string|null $host where it connects, null when it waits for others to connect or is not on the network
     */
    public function __construct(
        public string $name,
        public BrokerDirectionEnum $direction,
        public string $type,
        public ?string $host = null,
        public ?int $port = null,
        public ?bool $isEncrypted = false,
    ) {
        Assert::stringNotEmpty($name);
    }

    public function isOnNetwork(): bool
    {
        return $this->port !== null;
    }

    public function isListening(): bool
    {
        return $this->isOnNetwork() && $this->host === null;
    }

    public function connectsToItsOwnServer(): bool
    {
        return $this->host !== null && self::isLocal($this->host);
    }

    /**
     * Whether the address is the one a server gives to itself.
     */
    public static function isLocal(string $address): bool
    {
        return \in_array(mb_strtolower($address), ['localhost', '::1'], true) || str_starts_with($address, '127.');
    }
}
