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
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\UploadMediaCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\ReservedMediaFolderNameException;
use App\MonitoringConfiguration\Domain\Repository\MediaFolderRepository;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaImageOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\UploadMediaInput;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<UploadMediaInput, MediaImageOutput>
 */
final readonly class UploadMediaProcessor implements ProcessorInterface
{
    /**
     * Files uploaded in parallel to the same new folder race to create it: the losers wait for the winner's
     * folder to show, this many times, a tenth of a second apart. When an upload fails after its new folder was
     * created, the folder stays, empty: it was committed on its own, for the other uploads of the batch.
     */
    private const FOLDER_LOOKUP_ATTEMPTS = 5;
    private const FOLDER_LOOKUP_DELAY_MICROSECONDS = 100_000;

    public function __construct(
        private CommandBus $commandBus,
        private MediaFolderRepository $folderRepository,
        private MediaImageOutputBuilder $builder,
        private Security $security,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): MediaImageOutput
    {
        Assert::isInstanceOf($data, UploadMediaInput::class);
        Assert::isInstanceOf($data->file, UploadedFile::class);
        Assert::boolean($data->overwrite);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $folderId = is_int($data->folderId)
            ? new MediaDirectoryId($data->folderId)
            : $this->folderNamed(new MediaDirectory((string) $data->folderName));

        $media = $this->commandBus->execute(new UploadMediaCommand(
            folderId: $folderId,
            name: MediaName::fromUploadedFilename($data->file->getClientOriginalName()),
            uploadedFilePath: $data->file->getPathname(),
            comment: $data->comment,
            overwrite: $data->overwrite,
            actor: $credentialUser->credential->actingUser(),
        ));
        Assert::isInstanceOf($media, Media::class);

        return $this->builder->build([$media])[0];
    }

    /**
     * The folder of that name, created when missing.
     *
     * @throws ReservedMediaFolderNameException when the name differs by case only from a system folder's
     * @throws MediaDirectoryOnDiskException when a directory of that name is on disk without a folder
     */
    private function folderNamed(MediaDirectory $name): MediaDirectoryId
    {
        $folder = $this->folderRepository->findOneByName($name);
        if (! $folder instanceof MediaFolder) {
            try {
                $folder = $this->commandBus->execute(new CreateMediaFolderCommand($name, null));
                Assert::isInstanceOf($folder, MediaFolder::class);

                return $folder->id();
            } catch (MediaFolderAlreadyExistsException|MediaDirectoryOnDiskException $exception) {
                // a concurrent upload created it, or a directory nobody registered is in the way
                $folder = $this->awaitFolder($name);
                if (! $folder instanceof MediaFolder) {
                    throw $exception instanceof MediaDirectoryOnDiskException ? new MediaDirectoryOnDiskException($name, 'folderName') : $exception;
                }
            }
        }

        if ($folder->isSystem()) {
            throw new ReservedMediaFolderNameException($folder->name, 'folderName');
        }

        return $folder->id();
    }

    /**
     * The folder a concurrent upload is creating, once its transaction commits; null when none shows in time.
     */
    private function awaitFolder(MediaDirectory $name): ?MediaFolder
    {
        for ($attempt = 1; $attempt <= self::FOLDER_LOOKUP_ATTEMPTS; $attempt++) {
            $folder = $this->folderRepository->findOneByName($name);
            if ($folder instanceof MediaFolder) {
                return $folder;
            }

            usleep(self::FOLDER_LOOKUP_DELAY_MICROSECONDS);
        }

        return null;
    }
}
