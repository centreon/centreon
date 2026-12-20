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

namespace App\MonitoringConfiguration\Infrastructure\Validator;

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use App\Shared\Domain\Collection;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's check. Skips a list holding an invalid item, which its own constraints report.
 */
final class SelectableServiceTemplatePairsValidator extends ConstraintValidator
{
    public function __construct(
        private readonly ServiceTemplatePairChoiceRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof SelectableServiceTemplatePairs) {
            throw new UnexpectedTypeException($constraint, SelectableServiceTemplatePairs::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        $pairs = [];
        foreach ($value as $item) {
            if (! $item instanceof ServiceGroupServiceTemplateInput
                || ! is_int($item->hostTemplateId) || $item->hostTemplateId < 1
                || ! is_int($item->serviceTemplateId) || $item->serviceTemplateId < 1
            ) {
                return;
            }
            $pairs[] = new ServiceTemplatePair(new HostTemplateId($item->hostTemplateId), new ServiceTemplateId($item->serviceTemplateId));
        }

        $offered = [];
        $criteria = ServiceTemplatePairChoiceCriteria::unscoped()->withPairs(new Collection($pairs, ServiceTemplatePair::class));
        foreach ($this->repository->findAll($criteria) as $choice) {
            /** @var ServiceTemplatePairChoice $choice */
            $offered[$choice->hostTemplateId->value . '-' . $choice->serviceTemplateId->value] = true;
        }

        foreach ($pairs as $pair) {
            if (! isset($offered[$pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value])) {
                $this->context->buildViolation($constraint->message)->addViolation();

                return;
            }
        }
    }
}
