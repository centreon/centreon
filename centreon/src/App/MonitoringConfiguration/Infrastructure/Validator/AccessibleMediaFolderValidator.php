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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Early duplicate of the handlers' own check, for a field-level 422: the folder is one of the user's image
 * folders, and not a system folder. An unknown folder and a folder out of reach answer alike.
 *
 * Declared after Assert\Positive inside an Assert\Sequentially: MediaDirectoryId asserts a strictly positive int.
 */
final class AccessibleMediaFolderValidator extends ConstraintValidator
{
    public function __construct(
        private readonly Security $security,
        private readonly MediaFolderRepository $folderRepository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof AccessibleMediaFolder) {
            throw new UnexpectedTypeException($constraint, AccessibleMediaFolder::class);
        }

        if (! is_int($value) || $value < 1) {
            return;
        }

        $credentialUser = $this->security->getUser();
        if (! $credentialUser instanceof CredentialUser) {
            return;
        }

        $folder = $this->folderRepository->findOneInUserFolders(new MediaDirectoryId($value), $credentialUser->credential->actingUser());
        if (! $folder instanceof MediaFolder) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
