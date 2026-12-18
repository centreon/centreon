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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Validator;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidMediaFile;
use App\MonitoringConfiguration\Infrastructure\Validator\ValidMediaFileValidator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFileValidator;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;

/**
 * @extends ConstraintValidatorTestCase<ValidMediaFileValidator>
 */
final class ValidMediaFileValidatorTest extends ConstraintValidatorTestCase
{
    use TemporaryMediaRoot;

    private FakeMediaFileValidator $fileValidator;

    protected function setUp(): void
    {
        $this->fileValidator = new FakeMediaFileValidator();
        $this->createMediaRoot();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->removeMediaRoot();
        parent::tearDown();
    }

    public function testAValidFileRaisesNoViolation(): void
    {
        $file = $this->uploadedFile('Logo.PNG');

        $this->validator->validate($file, new ValidMediaFile());

        $this->assertNoViolation();
        self::assertSame([[$file->getPathname(), MediaExtensionEnum::Png]], $this->fileValidator->uploadedFiles);
    }

    public function testNoFileIsLeftToNotNull(): void
    {
        $this->validator->validate(null, new ValidMediaFile());

        $this->assertNoViolation();
    }

    public function testAFileOverThePhpLimitIsTooLarge(): void
    {
        $this->validator->validate($this->uploadedFile('logo.png', \UPLOAD_ERR_INI_SIZE), new ValidMediaFile());

        $this->buildViolation('The file is larger than 2,000,000 bytes.')->assertRaised();
        self::assertSame([], $this->fileValidator->uploadedFiles);
    }

    public function testAFailedUploadRaisesAViolation(): void
    {
        $constraint = new ValidMediaFile();
        $this->validator->validate($this->uploadedFile('logo.png', \UPLOAD_ERR_PARTIAL), $constraint);

        $this->buildViolation($constraint->uploadFailedMessage)->assertRaised();
    }

    public function testAFileThatIsNotAnImageFormatRaisesAViolation(): void
    {
        $this->validator->validate($this->uploadedFile('archive.zip'), new ValidMediaFile());

        $this->buildViolation('The file must be a PNG, JPEG, GIF or SVG image.')->assertRaised();
        self::assertSame([], $this->fileValidator->uploadedFiles);
    }

    public function testAFileNameWithNothingUsableRaisesAViolation(): void
    {
        $this->validator->validate($this->uploadedFile('@@@.png'), new ValidMediaFile());

        $this->buildViolation('The file name must contain at least one letter or digit.')->assertRaised();
    }

    public function testAnInvalidContentRaisesItsReason(): void
    {
        $this->fileValidator->uploadFailure = InvalidMediaFileException::contentMismatch('png');

        $this->validator->validate($this->uploadedFile('shell.png'), new ValidMediaFile());

        $this->buildViolation('The content of the file is not a PNG image.')->assertRaised();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ValidMediaFileValidator($this->fileValidator);
    }

    private function uploadedFile(string $clientName, int $error = \UPLOAD_ERR_OK): UploadedFile
    {
        $path = $this->writeMediaFile('uploads', bin2hex(random_bytes(4)), 'content');

        return new UploadedFile($path, $clientName, null, $error, test: true);
    }
}
