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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\UploadMediaInput;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Webmozart\Assert\Assert;

/**
 * Reads an upload from its multipart form, which API Platform does not deserialize. The fields arrive as
 * text: an integer or a boolean field is converted when it holds one, and kept as sent otherwise, so that
 * the validation names it.
 *
 * @implements ProviderInterface<UploadMediaInput>
 */
final readonly class UploadMediaInputProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UploadMediaInput
    {
        $request = $context['request'] ?? null;
        Assert::isInstanceOf($request, Request::class);

        if (! str_starts_with(mb_strtolower((string) $request->headers->get('CONTENT_TYPE', '')), 'multipart/form-data')) {
            throw new UnsupportedMediaTypeHttpException('The image must be sent as multipart/form-data.');
        }

        $file = $request->files->get('file');

        return new UploadMediaInput(
            file: $file instanceof UploadedFile ? $file : null,
            folderId: $this->integer($request->request->get('folder_id')),
            folderName: $this->text($request->request->get('folder_name')),
            comment: $this->text($request->request->get('comment')),
            overwrite: $this->boolean($request->request->get('overwrite')),
        );
    }

    private function integer(string|int|float|bool|null $value): int|string|null
    {
        $value = $this->text($value);

        return $value !== null && preg_match('/^\d{1,10}$/', $value) === 1 ? (int) $value : $value;
    }

    private function text(string|int|float|bool|null $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function boolean(string|int|float|bool|null $value): bool|string
    {
        $value = $this->text($value);
        if ($value === null) {
            return false;
        }

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE) ?? $value;
    }
}
