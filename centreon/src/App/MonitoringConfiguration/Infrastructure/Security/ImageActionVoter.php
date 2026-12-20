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

namespace App\MonitoringConfiguration\Infrastructure\Security;

use App\MonitoringConfiguration\Domain\Security\ImageActionEnum;
use App\MonitoringConfiguration\Domain\Security\ImagePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\UploadMediaInput;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Every image write needs the images menu in read and write mode. Managing the folders, the media root as a
 * whole, also needs access to all image folders, which an admin always has: uploading into a new folder is
 * managing folders.
 *
 * @extends Voter<value-of<ImageActionEnum>, mixed>
 */
final class ImageActionVoter extends Voter
{
    public function __construct(
        private readonly AccessScopeResolver $accessScopes,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match (ImageActionEnum::tryFrom($attribute)) {
            ImageActionEnum::ManageFolders => true,
            ImageActionEnum::Upload => $subject instanceof UploadMediaInput,
            null => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        if (! $user->credential->isPermissionGranted(new Permission(ImagePermissionEnum::CanReadAndWrite->value))) {
            $vote?->addReason(sprintf('The user has not the "%s" permission.', ImagePermissionEnum::CanReadAndWrite->value));

            return false;
        }

        $managesFolders = ImageActionEnum::from($attribute) === ImageActionEnum::ManageFolders
            || ($subject instanceof UploadMediaInput && $subject->folderName !== null);
        if ($managesFolders && ! $this->accessScopes->imageFolders($user->credential->actingUser())->isUnrestricted()) {
            $vote?->addReason('The user has not access to all image folders.');

            return false;
        }

        return true;
    }
}
