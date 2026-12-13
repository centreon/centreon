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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Exception\MediaMovedMeanwhileException;
use App\MonitoringConfiguration\Domain\Exception\MediaNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\MediaRepository;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use App\Shared\Application\Command\AsCommandHandler;

/**
 * The file is deleted last, so that a failure to delete it rolls the database back. A failure of the commit itself,
 * after this handler returns, is not covered: the image stays registered without its file, and a synchronization
 * forgets it.
 */
#[AsCommandHandler]
final readonly class DeleteMediaCommandHandler
{
    public function __construct(
        private MediaRepository $mediaRepository,
        private MediaFileStorageInterface $storage,
        private MediaFolderLocks $locks,
    ) {
    }

    /**
     * @throws MediaNotFoundException
     * @throws MediaMovedMeanwhileException
     */
    public function __invoke(DeleteMediaCommand $command): void
    {
        // an upload or a move into its folder waits, rather than reusing its name while its file is being deleted
        $media = $this->locks->lockAndFindMedia($command->id, $command->actor);
        if (! $media instanceof Media) {
            throw new MediaNotFoundException($command->id->value);
        }

        $this->mediaRepository->delete($media->id());
        $this->storage->delete($media->directory, $media->name);
    }
}
