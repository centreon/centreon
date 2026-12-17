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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Downtime;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeServiceOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * The status is the one the downtime has at the time it was read.
 *
 * @implements TransformerInterface<DowntimeAt, DowntimeResource>
 */
final readonly class DowntimeResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): DowntimeResource
    {
        $readAt = $from->readAt;
        $from = $from->downtime;
        $resource = $from->resource;
        $service = null;
        if (! $resource->isHost()) {
            $description = (string) $resource->serviceDescription;
            $service = new DowntimeServiceOutput(
                id: (int) $resource->id->serviceId,
                name: $resource->serviceDisplayName ?? $description,
                description: $description,
            );
        }

        return new DowntimeResource(
            id: $from->id()->value,
            resourceType: ($resource->isHost() ? MonitoredResourceTypeEnum::Host : MonitoredResourceTypeEnum::Service)->value,
            host: new DowntimeHostOutput($resource->id->hostId, $resource->hostName),
            service: $service,
            author: $from->author,
            comment: $from->comment,
            entryTime: $from->entryTime,
            startTime: $from->startTime,
            endTime: $from->endTime,
            actualStartTime: $from->actualStartTime,
            actualEndTime: $from->actualEndTime,
            duration: $from->duration,
            fixed: $from->fixed,
            status: $from->statusAt($readAt)->value,
            isRecurrent: $from->isRecurrent(),
            isCancellable: $from->isCancellableAt($readAt),
        );
    }
}
