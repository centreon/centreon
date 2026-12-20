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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;

/**
 * Accepts every file unless told otherwise: the real checks are pinned by MediaFileValidatorTest.
 */
final class FakeMediaFileValidator implements MediaFileValidatorInterface
{
    /** @var ?string what an accepted upload holds; its path prefixed with "content of " when null */
    public ?string $uploadedContent = null;

    public ?InvalidMediaFileException $uploadFailure = null;

    /** @var list<string> contents {@see validateContent()} refuses */
    public array $invalidContents = [];

    /** @var array<string, string> what {@see validateContent()} turns a content into, as an SVG sanitizing would */
    public array $sanitized = [];

    /** @var list<array{string, MediaExtensionEnum}> */
    public array $uploadedFiles = [];

    public function validateUploadedFile(string $path, MediaExtensionEnum $extension): string
    {
        $this->uploadedFiles[] = [$path, $extension];
        if ($this->uploadFailure instanceof InvalidMediaFileException) {
            throw $this->uploadFailure;
        }

        return $this->uploadedContent ?? "content of {$path}";
    }

    public function validateContent(string $content, MediaExtensionEnum $extension): string
    {
        if (in_array($content, $this->invalidContents, true)) {
            throw InvalidMediaFileException::contentMismatch($extension->value);
        }

        return $this->sanitized[$content] ?? $content;
    }
}
