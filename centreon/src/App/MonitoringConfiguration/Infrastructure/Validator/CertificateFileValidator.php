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

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AbstractConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\CreateAgentConfigurationInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\AgentConfiguration\UpdateAgentConfigurationInput;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * The domain refuses the same paths; the extension is checked here only.
 */
final class CertificateFileValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof CertificateFile) {
            throw new UnexpectedTypeException($constraint, CertificateFile::class);
        }

        if (! is_string($value) || $value === '') {
            return;
        }

        if (! ($constraint->anyExtensionWithoutTls && $this->isWithoutTls()) && ! in_array(pathinfo($value, PATHINFO_EXTENSION), $constraint->extensions, true)) {
            $this->context->buildViolation($constraint->extensionMessage)
                ->setParameter('{{ extensions }}', implode(', ', $constraint->extensions))
                ->addViolation();

            return;
        }

        try {
            AbstractConfigurationParameters::normalizeCertificatePath($value, 'certificate');
        } catch (\InvalidArgumentException) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }

    private function isWithoutTls(): bool
    {
        $input = $this->context->getRoot();

        return ($input instanceof CreateAgentConfigurationInput || $input instanceof UpdateAgentConfigurationInput)
            && $input->connectionMode === ConnectionModeEnum::NO_TLS;
    }
}
