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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentServiceOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<Comment, CommentResource>
 */
final readonly class CommentResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): CommentResource
    {
        $resource = $from->resource;
        $service = null;
        if (! $resource->isHost()) {
            $description = (string) $resource->serviceDescription;
            $service = new CommentServiceOutput(
                id: (int) $resource->id->serviceId,
                name: $resource->serviceDisplayName ?? $description,
                description: $description,
            );
        }

        return new CommentResource(
            id: $from->id()->value,
            resourceType: ($resource->isHost() ? MonitoredResourceTypeEnum::Host : MonitoredResourceTypeEnum::Service)->value,
            host: new CommentHostOutput($resource->id->hostId, $resource->hostName),
            service: $service,
            author: $from->author,
            text: $from->text,
            entryTime: $from->entryTime,
            persistent: $from->persistent,
            entryType: $from->entryType?->value,
        );
    }
}
