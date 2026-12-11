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

use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice\ServiceChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceChoiceRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's check; unknown and hidden ids answer alike. Needs a prior IdList.
 */
final class SelectableServicesValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly ServiceChoiceRepository $repository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof SelectableServices) {
            throw new UnexpectedTypeException($constraint, SelectableServices::class);
        }

        if (! is_array($value) || $value === []) {
            return;
        }

        $credentialUser = $this->security->getUser();
        if (! $credentialUser instanceof CredentialUser) {
            return;
        }

        /** @var list<int> $requestedIds */
        $requestedIds = $value;
        $criteria = ServiceChoiceCriteria::forActor($credentialUser->credential->actingUser())->withServiceIds(new Collection(
            array_map(static fn (int $id): ServiceId => new ServiceId($id), $requestedIds),
            ServiceId::class,
        ));

        $offeredIds = [];
        foreach ($this->repository->findAll($criteria) as $choice) {
            /** @var ServiceChoice $choice */
            $offeredIds[] = $choice->id->value;
        }

        if (array_diff($requestedIds, $offeredIds) !== []) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
