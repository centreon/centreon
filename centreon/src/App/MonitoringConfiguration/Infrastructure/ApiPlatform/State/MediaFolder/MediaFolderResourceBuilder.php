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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\MediaFolder;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\MediaFolder\MediaFolderResource;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the folders of a page with their image counts and references, in one query each.
 */
final readonly class MediaFolderResourceBuilder
{
    /**
     * @param TransformerInterface<MediaFolderSummary, MediaFolderResource> $transformer
     */
    public function __construct(
        #[Autowire(service: MediaFolderResourceTransformer::class)]
        private TransformerInterface $transformer,
        private MediaFolderRepository $repository,
    ) {
    }

    /**
     * @param iterable<MediaFolder> $folders
     *
     * @return list<MediaFolderResource>
     */
    public function build(iterable $folders): array
    {
        $folders = array_values(is_array($folders) ? $folders : iterator_to_array($folders, false));
        $ids = new Collection(
            array_map(static fn (MediaFolder $folder): MediaDirectoryId => $folder->id(), $folders),
            MediaDirectoryId::class,
        );
        $counts = $this->repository->countMedia($ids);
        $usages = $this->repository->findUsages($ids)->toArray();

        return array_map(
            fn (MediaFolder $folder): MediaFolderResource => $this->transformer->transform(new MediaFolderSummary(
                folder: $folder,
                imageCount: $counts[$folder->id()->value] ?? 0,
                usage: $usages[$folder->id()->value] ?? new MediaUsage(),
            )),
            $folders,
        );
    }
}
