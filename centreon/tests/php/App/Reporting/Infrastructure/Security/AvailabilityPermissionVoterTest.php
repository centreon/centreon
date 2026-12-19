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

namespace Tests\App\Reporting\Infrastructure\Security;

use App\Reporting\Domain\Security\AvailabilityPermissionEnum;
use App\Reporting\Infrastructure\Security\AvailabilityPermissionVoter;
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

final class AvailabilityPermissionVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{AvailabilityPermissionEnum}>
     */
    public static function providePermissions(): iterable
    {
        foreach (AvailabilityPermissionEnum::cases() as $permission) {
            yield $permission->value => [$permission];
        }
    }

    public function testItAbstainsOnAnUnrelatedAttribute(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->credential(), 'can_read_activity_log'));
    }

    #[DataProvider('providePermissions')]
    public function testItGrantsTheMatchingPermissionOnly(AvailabilityPermissionEnum $permission): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission($permission->value));

        foreach (AvailabilityPermissionEnum::cases() as $attribute) {
            self::assertSame(
                $attribute === $permission ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED,
                $this->vote($credential, $attribute->value),
                $attribute->value,
            );
        }
    }

    #[DataProvider('providePermissions')]
    public function testItGrantsASuperAdmin(AvailabilityPermissionEnum $permission): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($credential, $permission->value));
    }

    public function testItDeniesAnUnauthenticatedUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new AvailabilityPermissionVoter())->vote(new NullToken(), null, [AvailabilityPermissionEnum::CanReadHosts->value]),
        );
    }

    private function vote(Credential $credential, string $attribute): int
    {
        return (new AvailabilityPermissionVoter())->vote(new UsernamePasswordToken(new CredentialUser($credential), 'main'), null, [$attribute]);
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('reporter'), userId: new UserId(1), active: true);
    }
}
