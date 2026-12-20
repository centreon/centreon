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

use App\MonitoringConfiguration\Domain\Security\ImageActionEnum;
use App\MonitoringConfiguration\Domain\Security\ImagePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\Security\ImagePermissionVoter;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ImagePermissionVoterTest extends TestCase
{
    public function testAbstainsOnAnUnrelatedAttribute(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new ImagePermissionVoter())->vote($this->tokenFor($this->credential()), null, [ImageActionEnum::ManageFolders->value]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new ImagePermissionVoter())->vote(new NullToken(), null, [ImagePermissionEnum::CanRead->value]),
        );
    }

    /**
     * @return iterable<string, array{list<ImagePermissionEnum>, ImagePermissionEnum, int}>
     */
    public static function provideRights(): iterable
    {
        yield 'reading with the page read-only' => [[ImagePermissionEnum::CanRead], ImagePermissionEnum::CanRead, VoterInterface::ACCESS_GRANTED];

        yield 'writing with the page read-only' => [[ImagePermissionEnum::CanRead], ImagePermissionEnum::CanReadAndWrite, VoterInterface::ACCESS_DENIED];

        yield 'writing with the page read and write' => [[ImagePermissionEnum::CanReadAndWrite], ImagePermissionEnum::CanReadAndWrite, VoterInterface::ACCESS_GRANTED];

        // read-only is a distinct permission, each operation asks for either
        yield 'read-only attribute with the page read and write' => [[ImagePermissionEnum::CanReadAndWrite], ImagePermissionEnum::CanRead, VoterInterface::ACCESS_DENIED];

        yield 'without the page' => [[], ImagePermissionEnum::CanRead, VoterInterface::ACCESS_DENIED];
    }

    /**
     * @param list<ImagePermissionEnum> $granted
     */
    #[DataProvider('provideRights')]
    public function testItGrantsThePermissionsOfTheMenu(array $granted, ImagePermissionEnum $attribute, int $expected): void
    {
        $credential = $this->credential();
        foreach ($granted as $permission) {
            $credential->grantPermission(new Permission($permission->value));
        }

        self::assertSame($expected, (new ImagePermissionVoter())->vote($this->tokenFor($credential), null, [$attribute->value]));
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new ImagePermissionVoter())->vote($this->tokenFor($credential), null, [ImagePermissionEnum::CanReadAndWrite->value]),
        );
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('editor'), userId: new UserId(1), active: true);
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
