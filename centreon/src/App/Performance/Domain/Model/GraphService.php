<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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
 * A host and service pair with graphed metrics. A service id alone does not identify it: a service
 * attached through a host group has one service id on every host of the group. Its own id is the id of
 * the pair in the real-time storage.
 */
final readonly class GraphService
{
    public function __construct(
        public int $id,
        public int $hostId,
        public string $hostName,
        public int $serviceId,
        public string $name,
    ) {
        Assert::positiveInteger($id);
        Assert::positiveInteger($hostId);
        Assert::stringNotEmpty($hostName);
        Assert::positiveInteger($serviceId);
        Assert::stringNotEmpty($name);
    }
}
