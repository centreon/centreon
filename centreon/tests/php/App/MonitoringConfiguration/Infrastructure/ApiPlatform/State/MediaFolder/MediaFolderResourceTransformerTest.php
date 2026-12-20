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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\MediaFolderResourceTransformer;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder\MediaFolderSummary;
use PHPUnit\Framework\TestCase;

final class MediaFolderResourceTransformerTest extends TestCase
{
    public function testItExposesTheFolderWithItsImageCountAndItsReferences(): void
    {
        $resource = (new MediaFolderResourceTransformer())->transform(new MediaFolderSummary(
            folder: new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos'), 'Customer logos'),
            imageCount: 12,
            usage: new MediaUsage(['host_icon' => 4, 'dashboard_thumbnail' => 1]),
        ));

        self::assertSame(3, $resource->id);
        self::assertSame('logos', $resource->name);
        self::assertSame('Customer logos', $resource->comment);
        self::assertSame(12, $resource->imageCount);
        self::assertSame(5, $resource->usedBy);
    }

    public function testAFolderWithoutCommentHasNone(): void
    {
        $resource = (new MediaFolderResourceTransformer())->transform(new MediaFolderSummary(
            folder: new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('logos')),
            imageCount: 0,
            usage: new MediaUsage(),
        ));

        self::assertNull($resource->comment);
        self::assertSame(0, $resource->usedBy);
    }
}
