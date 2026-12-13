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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Webmozart\Assert\InvalidArgumentException;

/**
 * Early duplicate of the upload handler's own check, for a field-level 422 with the reason of the refusal.
 */
final class ValidMediaFileValidator extends ConstraintValidator
{
    public function __construct(
        private readonly MediaFileValidatorInterface $fileValidator,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof ValidMediaFile) {
            throw new UnexpectedTypeException($constraint, ValidMediaFile::class);
        }

        if (! $value instanceof UploadedFile) {
            return;
        }

        if ($value->getError() === \UPLOAD_ERR_INI_SIZE || $value->getError() === \UPLOAD_ERR_FORM_SIZE) {
            $this->context->buildViolation(InvalidMediaFileException::tooLarge(Media::MAX_FILE_SIZE)->getMessage())->addViolation();

            return;
        }

        if (! $value->isValid()) {
            $this->context->buildViolation($constraint->uploadFailedMessage)->addViolation();

            return;
        }

        try {
            $name = MediaName::fromUploadedFilename($value->getClientOriginalName());
        } catch (InvalidArgumentException $exception) {
            $this->context->buildViolation($exception->getMessage())->addViolation();

            return;
        }

        $extension = $name->extension();
        if (! $extension instanceof \App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum) {
            return;
        }

        try {
            $this->fileValidator->validateUploadedFile($value->getPathname(), $extension);
        } catch (InvalidMediaFileException $exception) {
            $this->context->buildViolation($exception->getMessage())->addViolation();
        }
    }
}
