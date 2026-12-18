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
}
