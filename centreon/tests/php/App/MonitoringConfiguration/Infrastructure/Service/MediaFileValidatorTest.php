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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Service;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaExtensionEnum;
use App\MonitoringConfiguration\Domain\Exception\InvalidMediaFileException;
use App\MonitoringConfiguration\Infrastructure\Service\MediaFileValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\ImageFixtures;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;

final class MediaFileValidatorTest extends TestCase
{
    use TemporaryMediaRoot;

    private MediaFileValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new MediaFileValidator();
        $this->createMediaRoot();
    }

    protected function tearDown(): void
    {
        $this->removeMediaRoot();
    }

    /**
     * @return iterable<string, array{string, MediaExtensionEnum}>
     */
    public static function provideRasterImages(): iterable
    {
        yield 'png' => [ImageFixtures::png(), MediaExtensionEnum::Png];

        yield 'gif' => [ImageFixtures::gif(), MediaExtensionEnum::Gif];

        yield 'jpeg as .jpg' => [ImageFixtures::jpeg(), MediaExtensionEnum::Jpg];

        yield 'jpeg as .jpeg' => [ImageFixtures::jpeg(), MediaExtensionEnum::Jpeg];
    }

    #[DataProvider('provideRasterImages')]
    public function testARasterImageIsAcceptedAsItIs(string $content, MediaExtensionEnum $extension): void
    {
        self::assertSame($content, $this->validator->validateContent($content, $extension));
    }

    public function testAnSvgImageIsAccepted(): void
    {
        $content = $this->validator->validateContent(ImageFixtures::svg(), MediaExtensionEnum::Svg);

        self::assertStringContainsString('<svg', $content);
        self::assertStringContainsString('<rect', $content);
    }

    /**
     * @return iterable<string, array{string, MediaExtensionEnum}>
     */
    public static function provideSpoofedContents(): iterable
    {
        yield 'php code named .png' => [ImageFixtures::php(), MediaExtensionEnum::Png];

        yield 'php code named .svg' => [ImageFixtures::php(), MediaExtensionEnum::Svg];

        yield 'php code named .gif' => [ImageFixtures::php(), MediaExtensionEnum::Gif];

        yield 'jpeg named .png' => [ImageFixtures::jpeg(), MediaExtensionEnum::Png];

        yield 'gif named .jpg' => [ImageFixtures::gif(), MediaExtensionEnum::Jpg];

        yield 'png named .svg' => [ImageFixtures::png(), MediaExtensionEnum::Svg];

        yield 'svg named .png' => [ImageFixtures::svg(), MediaExtensionEnum::Png];
    }

    #[DataProvider('provideSpoofedContents')]
    public function testAContentThatIsNotOfItsExtensionIsRefused(string $content, MediaExtensionEnum $extension): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage(sprintf('The content of the file is not a %s image.', mb_strtoupper($extension->value)));

        $this->validator->validateContent($content, $extension);
    }

    public function testAPngThatDoesNotDecodeIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The image could not be decoded.');

        $this->validator->validateContent(ImageFixtures::truncatedPng(), MediaExtensionEnum::Png);
    }

    public function testAnImageOfMorePixelsThanTheCapIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The image could not be decoded.');

        // a valid 3 x 3 image is 9 pixels
        (new MediaFileValidator(maxPixels: 8))->validateContent(ImageFixtures::png(3, 3), MediaExtensionEnum::Png);
    }

    public function testAnImageOfExactlyTheCapIsAccepted(): void
    {
        $png = ImageFixtures::png(3, 3);

        self::assertSame($png, (new MediaFileValidator(maxPixels: 9))->validateContent($png, MediaExtensionEnum::Png));
    }

    public function testAnEmptyContentIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file is empty.');

        $this->validator->validateContent('', MediaExtensionEnum::Png);
    }

    public function testAContentLargerThanTheMaximumIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file is larger than 2,000,000 bytes.');

        $this->validator->validateContent(ImageFixtures::png() . str_repeat("\0", Media::MAX_FILE_SIZE), MediaExtensionEnum::Png);
    }

    public function testAContentOfExactlyTheMaximumIsNotRefusedForItsSize(): void
    {
        $content = ImageFixtures::svg(str_repeat(' ', Media::MAX_FILE_SIZE - mb_strlen(ImageFixtures::svg(''), '8bit')));
        self::assertSame(Media::MAX_FILE_SIZE, mb_strlen($content, '8bit'));

        self::assertStringContainsString('<svg', $this->validator->validateContent($content, MediaExtensionEnum::Svg));
    }

    public function testAnUploadedImageIsReadAndAccepted(): void
    {
        $path = $this->writeMediaFile('upload', 'logo.png', ImageFixtures::png());

        self::assertSame(ImageFixtures::png(), $this->validator->validateUploadedFile($path, MediaExtensionEnum::Png));
    }

    public function testAnUploadedFileLargerThanTheMaximumIsRefused(): void
    {
        $path = $this->writeMediaFile('upload', 'big.png', str_repeat("\0", Media::MAX_FILE_SIZE + 1));

        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file is larger than 2,000,000 bytes.');

        $this->validator->validateUploadedFile($path, MediaExtensionEnum::Png);
    }

    public function testAMissingUploadedFileIsRefusedWithoutItsPath(): void
    {
        $path = $this->mediaPath('upload', 'missing.png');

        try {
            $this->validator->validateUploadedFile($path, MediaExtensionEnum::Png);
            self::fail('A missing file must be refused.');
        } catch (InvalidMediaFileException $exception) {
            self::assertSame('The file could not be read.', $exception->getMessage());
            self::assertStringNotContainsString((string) $this->mediaRoot, $exception->getMessage());
        }
    }

    public function testADirectoryIsNotAnUploadedFile(): void
    {
        mkdir($this->mediaPath('upload'), 0o775, true);

        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file could not be read.');

        $this->validator->validateUploadedFile($this->mediaPath('upload'), MediaExtensionEnum::Png);
    }

    public function testScriptsAndEventHandlersAreRemovedFromAnSvgImage(): void
    {
        $content = $this->validator->validateContent(ImageFixtures::svgWithScript(), MediaExtensionEnum::Svg);

        self::assertStringNotContainsStringIgnoringCase('<script', $content);
        self::assertStringNotContainsStringIgnoringCase('onclick', $content);
        self::assertStringNotContainsString('alert(', $content);
        self::assertStringContainsString('<svg', $content);
        self::assertStringContainsString('<rect', $content);
    }

    public function testExternalReferencesAreRemovedFromAnSvgImage(): void
    {
        $content = $this->validator->validateContent(ImageFixtures::svgWithExternalReference(), MediaExtensionEnum::Svg);

        self::assertStringNotContainsString('attacker.example', $content);
        self::assertStringContainsString('<svg', $content);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideActiveSvgContent(): iterable
    {
        $svg = static fn (string $body, string $rootAttributes = ''): string => '<?xml version="1.0" encoding="UTF-8"?>'
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="4" height="4"' . $rootAttributes . '>'
            . $body . '<rect width="4" height="4"/></svg>';

        yield 'onload on the root' => [$svg('', ' onload="alert(1)"'), ['onload', 'alert(']];

        yield 'a foreignObject body with onload' => [$svg('<foreignObject><body xmlns="http://www.w3.org/1999/xhtml" onload="alert(1)"/></foreignObject>'), ['onload', 'foreignObject', 'alert(']];

        yield 'an xlink:href to javascript' => [$svg('<a xlink:href="javascript:alert(1)"><text>x</text></a>'), ['javascript:']];

        yield 'a use href to data' => [$svg('<use href="data:image/svg+xml;base64,PHN2Zy8+"/>'), ['data:image']];

        yield 'a style importing a remote sheet' => [$svg('<style>@import url(http://attacker.example/a.css);</style>'), ['attacker.example']];

        yield 'a fill to a remote resource' => [$svg('<rect fill="url(http://attacker.example/#p)" width="1" height="1"/>'), ['attacker.example']];

        yield 'a prefixed svg:script' => [
            '<?xml version="1.0"?><svg:svg xmlns:svg="http://www.w3.org/2000/svg" width="4" height="4"><svg:script>alert(1)</svg:script><svg:rect width="4" height="4"/></svg:svg>',
            ['script', 'alert('],
        ];

        yield 'an upper-case SCRIPT' => [$svg('<SCRIPT>alert(1)</SCRIPT>'), ['alert(']];

        yield 'an external entity reading a local file' => [
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><text>&xxe;</text></svg>',
            ['root:', '/bin/'],
        ];
    }

    /**
     * @param list<string> $forbidden
     */
    #[DataProvider('provideActiveSvgContent')]
    public function testActiveContentNeverSurvivesInAnSvgImage(string $svg, array $forbidden): void
    {
        try {
            $content = $this->validator->validateContent($svg, MediaExtensionEnum::Svg);
        } catch (InvalidMediaFileException) {
            // refusing the image is as safe as cleaning it
            self::addToAssertionCount(1);

            return;
        }

        foreach ($forbidden as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, $content);
        }
    }

    public function testAnXmlDocumentThatIsNotAnSvgImageIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file is not a valid SVG image.');

        $this->validator->validateContent('<?xml version="1.0"?><html><body>hello</body></html>', MediaExtensionEnum::Svg);
    }

    public function testAMalformedSvgImageIsRefused(): void
    {
        $this->expectException(InvalidMediaFileException::class);
        $this->expectExceptionMessage('The file is not a valid SVG image.');

        $this->validator->validateContent('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><rect', MediaExtensionEnum::Svg);
    }
}
