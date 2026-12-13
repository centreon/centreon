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

namespace App\Monitoring\Domain\Exception;

use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeCancellationRefusalEnum;

/**
 * The downtime can no longer be cancelled, for the reason it carries. Nothing was sent (HTTP 409).
 */
final class DowntimeNotCancellableException extends \RuntimeException
{
    public function __construct(
        Downtime $downtime,
        public readonly DowntimeCancellationRefusalEnum $reason,
    ) {
        $subject = sprintf('%s "%s"', $downtime->isOnHost() ? 'the host' : 'the service', $downtime->resource->name());

        parent::__construct(match ($reason) {
            DowntimeCancellationRefusalEnum::Over => sprintf('The downtime of %s cannot be cancelled: it is no longer scheduled or in progress.', $subject),
            DowntimeCancellationRefusalEnum::PollerDeleted => sprintf('The downtime of %s cannot be cancelled: the poller that held it was deleted.', $subject),
            DowntimeCancellationRefusalEnum::NoEngineId => sprintf('The downtime of %s cannot be cancelled: the engine holding it never gave it an id.', $subject),
        });
    }
}
