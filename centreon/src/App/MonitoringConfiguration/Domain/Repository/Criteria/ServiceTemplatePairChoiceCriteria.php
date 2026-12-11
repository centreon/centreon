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

namespace App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\PaginableCriteria;
use App\Shared\Domain\Repository\PaginableCriteriaTrait;
use Webmozart\Assert\Assert;

/**
 * Never scoped to an actor, as the legacy selector: every pair is listed whoever asks.
 */
final class ServiceTemplatePairChoiceCriteria implements PaginableCriteria
{
    use PaginableCriteriaTrait;

    private ?string $hostTemplateOrServiceTemplateName = null;

    /** @var ?Collection<ServiceTemplatePair> */
    private ?Collection $pairs = null;

    private function __construct()
    {
    }

    public static function unscoped(): self
    {
        return new self();
    }

    /**
     * Matches the pairs whose host template name or service template name contains the given value.
     */
    public function withHostTemplateOrServiceTemplateName(string $value): self
    {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($value);

        $new = clone $this;
        $new->hostTemplateOrServiceTemplateName = $value;

        return $new;
    }

    public function getHostTemplateOrServiceTemplateName(): ?string
    {
        return $this->hostTemplateOrServiceTemplateName;
    }

    /**
     * Matches only these pairs.
     *
     * @param Collection<ServiceTemplatePair> $pairs
     */
    public function withPairs(Collection $pairs): self
    {
        $new = clone $this;
        $new->pairs = $pairs;

        return $new;
    }

    /**
     * @return ?Collection<ServiceTemplatePair>
     */
    public function getPairs(): ?Collection
    {
        return $this->pairs;
    }
}
