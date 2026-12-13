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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentServiceChoiceOutput;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * Names a service as users know it: by its display name, or its description when it has none, after the name of
 * its host. A meta service or a business activity is named alone: its host is technical.
 *
 * @implements TransformerInterface<MonitoredResource, CommentServiceChoiceOutput>
 */
final readonly class CommentServiceChoiceTransformer implements TransformerInterface
{
    private const META_SERVICES_HOST = '_Module_Meta';
    private const BUSINESS_ACTIVITIES_HOST_PREFIX = '_Module_BAM_';

    public function transform(mixed $from): CommentServiceChoiceOutput
    {
        Assert::false($from->isHost());

        $serviceName = $from->serviceDisplayName ?? (string) $from->serviceDescription;
        $isOnTechnicalHost = $from->hostName === self::META_SERVICES_HOST
            || str_starts_with($from->hostName, self::BUSINESS_ACTIVITIES_HOST_PREFIX);

        return new CommentServiceChoiceOutput(
            hostId: $from->id->hostId,
            serviceId: (int) $from->id->serviceId,
            name: $isOnTechnicalHost ? $serviceName : $from->hostName . ' / ' . $serviceName,
        );
    }
}
