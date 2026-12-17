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

namespace App\Monitoring\Domain\Model\Resource;

use Webmozart\Assert\Assert;

/**
 * A host or a service as the monitoring engine currently runs it: the names an external command addresses it
 * by, and the poller whose engine monitors it.
 */
final readonly class MonitoredResource
{
    /** How the module hosts are named: they carry meta services, business activities and the like, not real hosts. */
    public const MODULE_HOSTS_PREFIX = '_Module_';

    /** The host of the meta services. */
    public const META_SERVICES_HOST = '_Module_Meta';

    /** The hosts of the business activities, one per activity. */
    public const BUSINESS_ACTIVITIES_HOST_PREFIX = '_Module_BAM_';

    /**
     * @param string|null $serviceDisplayName the name users know a service by, when it differs from its
     *                                        description: a meta service is described `meta_<id>`
     */
    public function __construct(
        public MonitoredResourceId $id,
        public string $hostName,
        public ?string $serviceDescription,
        public int $pollerId,
        public ?string $serviceDisplayName = null,
    ) {
        Assert::stringNotEmpty($hostName);
        Assert::positiveInteger($pollerId);
        if ($id->isHost()) {
            Assert::null($serviceDescription);
        } else {
            Assert::stringNotEmpty($serviceDescription);
        }
    }

    public function isHost(): bool
    {
        return $this->id->isHost();
    }

    /**
     * Whether the resource hangs on a technical host that users do not know: a meta service or a business activity
     * is known by its own name alone.
     */
    public function isOnTechnicalHost(): bool
    {
        return $this->hostName === self::META_SERVICES_HOST
            || str_starts_with($this->hostName, self::BUSINESS_ACTIVITIES_HOST_PREFIX);
    }

    /**
     * The name users know the resource by: the host name; for a service its display name, or its description when it
     * has none, after the name of its host, or alone for a meta service or a business activity, whose host is
     * technical.
     */
    public function name(): string
    {
        if ($this->isHost()) {
            return $this->hostName;
        }

        $serviceName = $this->serviceDisplayName ?? (string) $this->serviceDescription;

        return $this->isOnTechnicalHost() ? $serviceName : $this->hostName . ' / ' . $serviceName;
    }
}
