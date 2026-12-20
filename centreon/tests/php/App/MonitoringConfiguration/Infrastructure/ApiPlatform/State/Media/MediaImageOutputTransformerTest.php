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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\MediaImage;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\MediaImageOutputTransformer;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media\MediaUrlGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class MediaImageOutputTransformerTest extends TestCase
{
    public function testItExposesTheImageWithItsFileAndItsReferenceCount(): void
    {
        $output = $this->transformer()->transform(new MediaImage(
            media: $this->media(),
            usage: new MediaUsage(['host_icon' => 2, 'service_icon' => 1]),
            fileInfo: new MediaFileInfo(1234, new \DateTimeImmutable('@1700000000')),
        ));

        self::assertSame(42, $output->id);
        self::assertSame('Logo', $output->name);
        self::assertSame('Logo.png', $output->path);
        self::assertSame('/centreon/img/media/logos/Logo.png', $output->url);
        self::assertSame(7, $output->folder->id);
        self::assertSame('logos', $output->folder->name);
        self::assertSame('Company logo', $output->comment);
        self::assertSame(1234, $output->size);
        self::assertSame(1_700_000_000, $output->updatedAt?->getTimestamp());
        self::assertSame(3, $output->usedBy);
        self::assertNull($output->usages, 'The references per kind are for a single image only.');
    }

    public function testADetailedImageHasItsReferencesPerKind(): void
    {
        $output = $this->transformer()->transform(new MediaImage(
            media: $this->media(),
            usage: new MediaUsage([
                'host_icon' => 1,
                'host_status_map_image' => 2,
                'host_vrml_image' => 3,
                'service_icon' => 4,
                'host_group_icon' => 5,
                'host_category_icon' => 6,
                'host_severity_icon' => 7,
                'service_category_icon' => 8,
                'service_severity_icon' => 9,
                'dashboard_thumbnail' => 10,
            ]),
            fileInfo: null,
            detailed: true,
        ));

        self::assertNotNull($output->usages);
        self::assertSame(
            [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
            [
                $output->usages->hostIcon,
                $output->usages->hostStatusMapImage,
                $output->usages->hostVrmlImage,
                $output->usages->serviceIcon,
                $output->usages->hostGroupIcon,
                $output->usages->hostCategoryIcon,
                $output->usages->hostSeverityIcon,
                $output->usages->serviceCategoryIcon,
                $output->usages->serviceSeverityIcon,
                $output->usages->dashboardThumbnail,
            ],
        );
        self::assertSame(55, $output->usedBy);
    }

    public function testAnImageWhoseFileIsMissingHasNoSizeNorTime(): void
    {
        $output = $this->transformer()->transform(new MediaImage($this->media(), new MediaUsage(), fileInfo: null));

        self::assertNull($output->size);
        self::assertNull($output->updatedAt);
        self::assertSame(0, $output->usedBy);
    }

    public function testTheUrlEncodesTheFileName(): void
    {
        $media = new Media(new MediaId(1), new MediaName('a b#c.png'), new MediaDirectory('logos'), new MediaDirectoryId(7));

        $output = $this->transformer()->transform(new MediaImage($media, new MediaUsage(), null));

        self::assertSame('/centreon/img/media/logos/a%20b%23c.png', $output->url);
        self::assertSame('a b#c', $output->name);
    }

    public function testALegacyFolderShowsItsNameAndServesFromItsDirectory(): void
    {
        $media = new Media(new MediaId(1), new MediaName('logo.png'), new MediaDirectory('brand_dir'), new MediaDirectoryId(7), null, new MediaDirectory('Brand'));

        $output = $this->transformer()->transform(new MediaImage($media, new MediaUsage(), null));

        self::assertSame('Brand', $output->folder->name);
        self::assertSame('/centreon/img/media/brand_dir/logo.png', $output->url);
    }

    private function media(): Media
    {
        return new Media(new MediaId(42), new MediaName('Logo.png'), new MediaDirectory('logos'), new MediaDirectoryId(7), 'Company logo');
    }

    private function transformer(): MediaImageOutputTransformer
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/centreon/api/administration/images', server: ['SCRIPT_FILENAME' => '/usr/share/centreon/www/index.php', 'SCRIPT_NAME' => '/centreon/index.php', 'PHP_SELF' => '/centreon/index.php']));

        return new MediaImageOutputTransformer(new MediaUrlGenerator('/img/media/', $requestStack));
    }
}
