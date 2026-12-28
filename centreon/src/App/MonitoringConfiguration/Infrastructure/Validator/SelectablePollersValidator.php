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

use App\MonitoringConfiguration\Application\Service\AgentConfigurationReferencesChecker;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\PollerAlreadyLinkedToAgentConfigurationException;
use App\MonitoringConfiguration\Domain\Exception\PollerNotFoundException;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early mirror of the handler's checks; unknown and hidden pollers answer alike. Needs a prior IdList.
 */
final class SelectablePollersValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly AgentConfigurationReferencesChecker $references,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof SelectablePollers) {
            throw new UnexpectedTypeException($constraint, SelectablePollers::class);
        }

        $credentialUser = $this->security->getUser();
        if (! is_array($value) || ! $credentialUser instanceof CredentialUser) {
            return;
        }

        /** @var list<int> $ids */
        $ids = $value;
        $pollerIds = new Collection(array_map(static fn (int $id): PollerId => new PollerId($id), $ids), PollerId::class);

        try {
            $this->references->assertPollersAccessible($pollerIds, $credentialUser->credential->actingUser());
            if ($constraint->mustBeFree) {
                $this->references->assertPollersFree($pollerIds);
            }
        } catch (PollerNotFoundException) {
            $this->context->buildViolation($constraint->message)->addViolation();
        } catch (PollerAlreadyLinkedToAgentConfigurationException) {
            $this->context->buildViolation($constraint->linkedMessage)->addViolation();
        }
    }
}
