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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Security;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Security\ImageActionEnum;
use App\MonitoringConfiguration\Domain\Security\ImagePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\UploadMediaInput;
use App\MonitoringConfiguration\Infrastructure\Security\ImageActionVoter;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;

final class ImageActionVoterTest extends TestCase
{
    private FakeResourceAccessRepository $resourceAccess;

    private ImageActionVoter $voter;

    protected function setUp(): void
    {
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->voter = new ImageActionVoter(new AccessScopeResolver($this->resourceAccess));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideUnsupportedVotes(): iterable
    {
        yield 'a permission' => [ImagePermissionEnum::CanReadAndWrite->value, null];

        yield 'another attribute' => ['some_other_attribute', null];

        yield 'an upload of another subject' => [ImageActionEnum::Upload->value, new \stdClass()];
    }

    #[DataProvider('provideUnsupportedVotes')]
    public function testAbstainsOnWhatItDoesNotDecide(string $attribute, mixed $subject): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->tokenFor($this->credential(true)), $subject, [$attribute]));
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), null, [ImageActionEnum::ManageFolders->value]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), self::upload(folderId: 3), [ImageActionEnum::Upload->value]));
    }

    /**
     * @return iterable<string, array{?bool, bool, int}>
     */
    public static function provideFolderManagementRights(): iterable
    {
        yield 'no page, all folders' => [null, true, VoterInterface::ACCESS_DENIED];

        yield 'read-only, all folders' => [false, true, VoterInterface::ACCESS_DENIED];

        yield 'read and write, some folders' => [true, false, VoterInterface::ACCESS_DENIED];

        yield 'read and write, all folders' => [true, true, VoterInterface::ACCESS_GRANTED];
    }

    /**
     * @param ?bool $readWrite null without the page, false read-only
     */
    #[DataProvider('provideFolderManagementRights')]
    public function testManagingFoldersNeedsThePageInReadAndWriteAndAllImageFolders(?bool $readWrite, bool $allFolders, int $expected): void
    {
        $this->givenFolderAccess($allFolders);

        self::assertSame($expected, $this->voter->vote($this->tokenFor($this->credential($readWrite)), null, [ImageActionEnum::ManageFolders->value]));
    }

    public function testAnAdminManagesFoldersWithoutAnyLookup(): void
    {
        $this->givenFolderAccess(false);
        $credential = $this->credential(null);
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->tokenFor($credential), null, [ImageActionEnum::ManageFolders->value]));
        self::assertArrayNotHasKey('findImageFolderAccessScope', $this->resourceAccess->lookups);
    }

    /**
     * @return iterable<string, array{?bool, bool, UploadMediaInput, int}>
     */
    public static function provideUploadRights(): iterable
    {
        yield 'an existing folder, read-only' => [false, true, self::upload(folderId: 3), VoterInterface::ACCESS_DENIED];

        yield 'an existing folder, no page' => [null, true, self::upload(folderId: 3), VoterInterface::ACCESS_DENIED];

        yield 'an existing folder, read and write, some folders' => [true, false, self::upload(folderId: 3), VoterInterface::ACCESS_GRANTED];

        yield 'a new folder, read and write, some folders' => [true, false, self::upload(folderName: 'new'), VoterInterface::ACCESS_DENIED];

        yield 'a new folder, read and write, all folders' => [true, true, self::upload(folderName: 'new'), VoterInterface::ACCESS_GRANTED];

        yield 'a new folder, read-only, all folders' => [false, true, self::upload(folderName: 'new'), VoterInterface::ACCESS_DENIED];
    }

    /**
     * @param ?bool $readWrite null without the page, false read-only
     */
    #[DataProvider('provideUploadRights')]
    public function testUploadingNeedsThePageInReadAndWriteAndAllFoldersForANewFolder(?bool $readWrite, bool $allFolders, UploadMediaInput $input, int $expected): void
    {
        $this->givenFolderAccess($allFolders);

        self::assertSame($expected, $this->voter->vote($this->tokenFor($this->credential($readWrite)), $input, [ImageActionEnum::Upload->value]));
    }

    public function testAnAdminUploadsIntoANewFolder(): void
    {
        $this->givenFolderAccess(false);
        $credential = $this->credential(null);
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->tokenFor($credential), self::upload(folderName: 'new'), [ImageActionEnum::Upload->value]));
    }

    private static function upload(?int $folderId = null, ?string $folderName = null): UploadMediaInput
    {
        return new UploadMediaInput(folderId: $folderId, folderName: $folderName);
    }

    private function givenFolderAccess(bool $allFolders): void
    {
        $this->resourceAccess->imageFolderScope = $allFolders
            ? AccessScope::unrestricted(MediaDirectoryId::class)
            : AccessScope::restrictedTo(MediaDirectoryId::class, [new MediaDirectoryId(3)]);
    }

    /**
     * @param ?bool $readWrite null without the page, false read-only
     */
    private function credential(?bool $readWrite): Credential
    {
        $credential = new Credential(identifier: new CredentialIdentifier('editor'), userId: new UserId(7), active: true);
        if ($readWrite !== null) {
            $credential->grantPermission(new Permission(
                ($readWrite ? ImagePermissionEnum::CanReadAndWrite : ImagePermissionEnum::CanRead)->value,
            ));
        }

        return $credential;
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
