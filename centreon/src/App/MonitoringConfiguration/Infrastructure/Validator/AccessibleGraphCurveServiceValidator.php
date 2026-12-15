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

use App\MonitoringConfiguration\Application\Service\GraphCurveServiceChecker;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\MonitoringConfiguration\Domain\Exception\GraphCurveServiceNotFoundException;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\GraphCurve\GraphCurveServiceInput;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the command handler's check; unknown and hidden services answer alike. Ids that are not positive
 * are left to the constraints of {@see GraphCurveServiceInput}.
 */
final class AccessibleGraphCurveServiceValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly GraphCurveServiceChecker $serviceChecker,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof AccessibleGraphCurveService) {
            throw new UnexpectedTypeException($constraint, AccessibleGraphCurveService::class);
        }

        if (! $value instanceof GraphCurveServiceInput || (int) $value->hostId <= 0 || (int) $value->serviceId <= 0) {
            return;
        }

        $credentialUser = $this->security->getUser();
        if (! $credentialUser instanceof CredentialUser) {
            return;
        }

        try {
            $this->serviceChecker->assertAccessible(
                new HostServicePair(new HostId((int) $value->hostId), new ServiceId((int) $value->serviceId)),
                $credentialUser->credential->actingUser(),
            );
        } catch (GraphCurveServiceNotFoundException) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
