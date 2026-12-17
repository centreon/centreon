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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\ServiceChoiceOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * Names a service as users know it, see MonitoredResource::name().
 *
 * @implements TransformerInterface<MonitoredResource, ServiceChoiceOutput>
 */
final readonly class ServiceChoiceTransformer implements TransformerInterface
{
    public function transform(mixed $from): ServiceChoiceOutput
    {
        Assert::false($from->isHost());

        return new ServiceChoiceOutput(hostId: $from->id->hostId, serviceId: (int) $from->id->serviceId, name: $from->name());
    }
}
