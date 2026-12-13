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

namespace Tests\App\MonitoringConfiguration\Infrastructure;

/**
 * Image files built on the fly, so that no binary fixture is committed.
 */
final class ImageFixtures
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function png(int $width = 4, int $height = 4): string
    {
        return self::raster(static fn (\GdImage $image): bool => imagepng($image), $width, $height);
    }

    public static function gif(): string
    {
        return self::raster(static fn (\GdImage $image): bool => imagegif($image));
    }

    public static function jpeg(): string
    {
        return self::raster(static fn (\GdImage $image): bool => imagejpeg($image));
    }

    public static function svg(string $body = '<rect width="4" height="4" fill="red"/>'): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4" viewBox="0 0 4 4">' . $body . '</svg>' . "\n";
    }

    public static function svgWithScript(): string
    {
        return self::svg('<script>alert(document.cookie)</script><rect width="4" height="4" onclick="alert(1)"/>');
    }

    public static function php(): string
    {
        return "<?php\nsystem(\$_GET['cmd']);\n";
    }

    /**
     * A valid PNG signature followed by garbage: libmagic calls it a PNG, GD cannot decode it.
     */
    public static function truncatedPng(): string
    {
        // unpack counts bytes, whatever the multibyte rules of the code style
        $header = unpack('a24signature', self::png());
        if (! is_array($header) || ! is_string($header['signature'] ?? null)) {
            throw new \RuntimeException('The PNG header cannot be read.');
        }

        return $header['signature'] . str_repeat("\0", 40);
    }

    /**
     * A PNG whose header announces the given dimensions, with no pixel data: enough for the size check, which
     * reads the header only.
     */
    public static function pngHeader(int $width, int $height): string
    {
        $header = 'IHDR' . pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $end = 'IEND';

        return "\x89PNG\r\n\x1a\n"
            . pack('N', 13) . $header . pack('N', crc32($header))
            . pack('N', 0) . $end . pack('N', crc32($end));
    }

    public static function svgWithExternalReference(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="4" height="4">'
            . '<image xlink:href="http://attacker.example/track.png" width="4" height="4"/>'
            . '<use href="https://attacker.example/sprite.svg#icon"/>'
            . '</svg>' . "\n";
    }

    /**
     * @param \Closure(\GdImage): bool $encode
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function raster(\Closure $encode, int $width = 4, int $height = 4): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new \RuntimeException('GD cannot create an image.');
        }

        ob_start();
        $encode($image);

        return (string) ob_get_clean();
    }
}
