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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsage;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaImageOutput;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the images of a page: their references in one query, their file's size and time from the disk.
 */
final readonly class MediaImageOutputBuilder
{
    /**
     * @param TransformerInterface<MediaImage, MediaImageOutput> $transformer
     */
    public function __construct(
        #[Autowire(service: MediaImageOutputTransformer::class)]
        private TransformerInterface $transformer,
        private MediaRepository $repository,
        private MediaFileStorageInterface $storage,
    ) {
    }

    /**
     * @param iterable<Media> $medias
     *
     * @return list<MediaImageOutput>
     */
    public function build(iterable $medias, bool $detailed = false): array
    {
        $medias = is_array($medias) ? $medias : iterator_to_array($medias, false);
        $usages = $this->repository->findUsages(new Collection(
            array_map(static fn (Media $media): MediaId => $media->id(), $medias),
            MediaId::class,
        ))->toArray();

        return array_map(
            fn (Media $media): MediaImageOutput => $this->transformer->transform(new MediaImage(
                media: $media,
                usage: $usages[$media->id()->value] ?? new MediaUsage(),
                fileInfo: $this->storage->findFileInfo($media->directory, $media->name),
                detailed: $detailed,
            )),
            array_values($medias),
        );
    }
}
