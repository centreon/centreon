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

use App\Shared\Domain\Exception\AggregateNotFoundException;

final class ServiceTemplatePairNotFoundException extends AggregateNotFoundException
{
    /**
     * @param list<array{hostTemplateId: int, serviceTemplateId: int}> $pairs
     */
    public function __construct(
        array $pairs,
        string $criterion = 'serviceTemplates',
        string $message = 'One or more service templates are not linked to their host template.',
    ) {
        parent::__construct([$criterion => $pairs], $message);
    }

    /**
     * Pairs asked to leave a service group that does not hold them.
     *
     * @param list<array{hostTemplateId: int, serviceTemplateId: int}> $pairs
     */
    public static function notInServiceGroup(array $pairs, string $criterion): self
    {
        return new self($pairs, $criterion, 'One or more service templates are not in the service group.');
    }
}
