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

namespace App\Performance\Infrastructure\ApiPlatform\State;

use ApiPlatform\Validator\Exception\ValidationException;
use App\Performance\Domain\Model\GraphMetric;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Performance\Domain\Repository\MetricCatalogRepository;
use App\Security\Domain\Aggregate\ActingUser;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Webmozart\Assert\Assert;

/**
 * Looks metric ids from a request up again among those the user may see: an id is never trusted, and an id the
 * user may not see is reported in the same words as an id that does not exist.
 */
final readonly class VisibleMetrics
{
    public function __construct(private MetricCatalogRepository $repository)
    {
    }

    /**
     * @param non-empty-list<int> $metricIds without duplicates
     *
     * @throws ValidationException on $propertyPath, naming every id that is not found
     *
     * @return non-empty-list<GraphMetric> in the order of $metricIds
     */
    public function require(ActingUser $actor, array $metricIds, string $propertyPath): array
    {
        /** @var array<int, GraphMetric> $visible */
        $visible = [];
        foreach ($this->repository->findMetrics(MetricCatalogCriteria::forActor($actor)->withMetricIds($metricIds)) as $metric) {
            $visible[$metric->id] = $metric;
        }

        $missing = array_values(array_diff($metricIds, array_keys($visible)));
        if ($missing !== []) {
            throw new ValidationException(new ConstraintViolationList([
                new ConstraintViolation(
                    sprintf('Metrics not found: %s.', implode(', ', $missing)),
                    null,
                    [],
                    null,
                    $propertyPath,
                    null,
                ),
            ]));
        }

        $metrics = array_map(static fn (int $id): GraphMetric => $visible[$id], $metricIds);
        Assert::notEmpty($metrics);

        return $metrics;
    }
}
