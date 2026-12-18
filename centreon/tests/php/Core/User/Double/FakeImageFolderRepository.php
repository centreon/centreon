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

namespace Tests\Core\User\Double;

use Centreon\Domain\RequestParameters\Interfaces\RequestParametersInterface;
use Core\Media\Application\Repository\ReadImageFolderRepositoryInterface;
use Core\ResourceAccess\Domain\Model\DatasetFilter\ResourceNamesById;

/**
 * Knows which access groups give access to every image folder. Only that check is implemented.
 */
final class FakeImageFolderRepository implements ReadImageFolderRepositoryInterface
{
    /**
     * @param list<int> $allFoldersAccessGroupIds the access groups giving access to every image folder
     */
    public function __construct(private array $allFoldersAccessGroupIds = [])
    {
    }

    public function hasAccessToAllImageFolders(array $accessGroups): bool
    {
        foreach ($accessGroups as $accessGroup) {
            if (in_array($accessGroup->getId(), $this->allFoldersAccessGroupIds, true)) {
                return true;
            }
        }

        return false;
    }

    public function findExistingFolderIds(array $folderIds): array
    {
        throw new \LogicException('Not implemented by this fake.');
    }

    public function findFolderNames(array $folderIds): ResourceNamesById
    {
        throw new \LogicException('Not implemented by this fake.');
    }

    public function findByRequestParameters(RequestParametersInterface $requestParameters): array
    {
        throw new \LogicException('Not implemented by this fake.');
    }

    public function findByRequestParametersAndAccessGroups(
        RequestParametersInterface $requestParameters,
        array $accessGroups,
    ): array {
        throw new \LogicException('Not implemented by this fake.');
    }
}
