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

namespace App\MonitoringConfiguration\Infrastructure\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Domain\Service\MediaFileValidatorInterface;
use enshrined\svgSanitize\Sanitizer;

/**
 * Judges a file by its bytes: the content type libmagic detects, a full decode by GD for a raster image, and
 * the SVG sanitizer the media API already relies on for a vector image.
 */
final readonly class MediaFileValidator implements MediaFileValidatorInterface
{
    /**
     * GD decodes into a truecolor image of about 4 bytes per pixel: 16 million pixels take some 64 MB, which fits
     * the 256 MB memory limit of the web server with room for the request itself. No icon or picture of the
     * platform needs more.
     */
    public const MAX_PIXELS = 16_000_000;

    /**
     * libmagic tells an SVG image without an XML declaration or a namespace from plain XML or text only in its
     * latest versions: the sanitizer, which parses it, is the actual check.
     */
    private const SVG_CONTENT_TYPES = ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain'];

    /**
     * @param int $maxPixels the largest image decoded, {@see MAX_PIXELS} but in tests
     */
    public function __construct(
        private int $maxPixels = self::MAX_PIXELS,
    ) {
    }

    public function validateUploadedFile(string $path, MediaExtensionEnum $extension): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw InvalidMediaFileException::unreadable();
        }

        $size = filesize($path);
        if ($size === false) {
            throw InvalidMediaFileException::unreadable();
        }

        // Checked before reading, so that an oversized file is never loaded.
        if ($size > Media::MAX_FILE_SIZE) {
            throw InvalidMediaFileException::tooLarge(Media::MAX_FILE_SIZE);
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw InvalidMediaFileException::unreadable();
        }

        return $this->validateContent($content, $extension);
    }

    public function validateContent(string $content, MediaExtensionEnum $extension): string
    {
        if ($content === '') {
            throw InvalidMediaFileException::empty();
        }

        // bytes, not characters: the content is binary
        if (mb_strlen($content, '8bit') > Media::MAX_FILE_SIZE) {
            throw InvalidMediaFileException::tooLarge(Media::MAX_FILE_SIZE);
        }

        $contentType = (new \finfo(\FILEINFO_MIME_TYPE))->buffer($content);
        if ($extension->isVector()) {
            if (! in_array($contentType, self::SVG_CONTENT_TYPES, true)) {
                throw InvalidMediaFileException::contentMismatch($extension->value);
            }

            return $this->sanitizeSvg($content);
        }

        if ($contentType !== $extension->mimeType()) {
            throw InvalidMediaFileException::contentMismatch($extension->value);
        }

        $this->assertDecodes($content);

        return $content;
    }

    private function assertDecodes(string $content): void
    {
        // GD reports a corrupt image with a warning: it is turned into the failure it stands for.
        set_error_handler(static fn (): bool => true);
        try {
            $size = getimagesizefromstring($content);
            if ($size === false || $size[0] < 1 || $size[1] < 1 || $this->maxPixels < $size[0] * $size[1]) {
                throw InvalidMediaFileException::undecodable();
            }

            $image = imagecreatefromstring($content);
            if ($image === false) {
                throw InvalidMediaFileException::undecodable();
            }
        } finally {
            restore_error_handler();
        }
    }

    private function sanitizeSvg(string $content): string
    {
        $sanitizer = new Sanitizer();
        $sanitizer->removeRemoteReferences(true);

        $sanitized = $sanitizer->sanitize($content);
        if ($sanitized === false || trim($sanitized) === '') {
            throw InvalidMediaFileException::invalidSvg();
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($sanitized, \LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded || $document->documentElement?->localName !== 'svg') {
            throw InvalidMediaFileException::invalidSvg();
        }

        return $sanitized;
    }
}
