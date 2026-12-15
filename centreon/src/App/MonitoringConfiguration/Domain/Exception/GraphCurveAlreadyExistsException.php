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

namespace App\MonitoringConfiguration\Domain\Exception;

use App\Shared\Domain\Exception\AggregateAlreadyExistsException;

/**
 * Another curve of the same scope (global, or the same service) already has this name or styles this metric.
 */
final class GraphCurveAlreadyExistsException extends AggregateAlreadyExistsException
{
    public static function withName(string $name): self
    {
        return new self(['name' => $name], sprintf("A curve named '%s' already exists for this scope.", $name));
    }

    public static function withMetricName(string $metricName): self
    {
        return new self(['metricName' => $metricName], sprintf("A curve already styles the metric '%s' for this scope.", $metricName));
    }
}
