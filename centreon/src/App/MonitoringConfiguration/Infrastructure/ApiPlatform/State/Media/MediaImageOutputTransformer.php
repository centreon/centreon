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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsageKindEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaImageFolderOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaImageOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaUsagesOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<MediaImage, MediaImageOutput>
 */
final readonly class MediaImageOutputTransformer implements TransformerInterface
{
    public function __construct(
        private MediaUrlGenerator $urlGenerator,
    ) {
    }

    public function transform(mixed $from): MediaImageOutput
    {
        $media = $from->media;

        return new MediaImageOutput(
            id: $media->id()->value,
            name: $media->name->baseName(),
            path: $media->name->value,
            url: $this->urlGenerator->generate($media),
            folder: new MediaImageFolderOutput($media->directoryId->value, $media->folderName->value),
            comment: $media->comment,
            size: $from->fileInfo?->size,
            updatedAt: $from->fileInfo?->modifiedAt,
            usedBy: $from->usage->total(),
            usages: $from->detailed ? $this->usages($from->usage) : null,
        );
    }

    private function usages(MediaUsage $usage): MediaUsagesOutput
    {
        return new MediaUsagesOutput(
            hostIcon: $usage->count(MediaUsageKindEnum::HostIcon),
            hostStatusMapImage: $usage->count(MediaUsageKindEnum::HostStatusMapImage),
            hostVrmlImage: $usage->count(MediaUsageKindEnum::HostVrmlImage),
            serviceIcon: $usage->count(MediaUsageKindEnum::ServiceIcon),
            hostGroupIcon: $usage->count(MediaUsageKindEnum::HostGroupIcon),
            hostCategoryIcon: $usage->count(MediaUsageKindEnum::HostCategoryIcon),
            hostSeverityIcon: $usage->count(MediaUsageKindEnum::HostSeverityIcon),
            serviceCategoryIcon: $usage->count(MediaUsageKindEnum::ServiceCategoryIcon),
            serviceSeverityIcon: $usage->count(MediaUsageKindEnum::ServiceSeverityIcon),
            dashboardThumbnail: $usage->count(MediaUsageKindEnum::DashboardThumbnail),
        );
    }
}
