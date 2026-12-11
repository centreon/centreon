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

namespace Tests\App\Performance\Infrastructure\Security;

use App\Performance\Domain\Security\PerformanceGraphPermissionEnum;
use App\Performance\Infrastructure\Security\PerformanceGraphPermissionVoter;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The Graphs menu right, and nothing else, grants the performance graphs operations.
 */
final class PerformanceGraphPermissionVoterTest extends TestCase
{
    private const CAN_READ = PerformanceGraphPermissionEnum::CanRead->value;

    public function testAbstainsOnAnUnrelatedAttribute(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new PerformanceGraphPermissionVoter())->vote($this->tokenFor($this->credential()), null, ['some_other_attribute'])
        );
    }

    public function testDeniesWithoutThePermission(): void
    {
        // a right on another page, such as service configuration, does not open the graphs
        $credential = $this->credential();
        $credential->grantPermission(new Permission('can_read_service'));

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new PerformanceGraphPermissionVoter())->vote($this->tokenFor($credential), null, [self::CAN_READ])
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new PerformanceGraphPermissionVoter())->vote(new NullToken(), null, [self::CAN_READ])
        );
    }

    public function testGrantsWithThePermission(): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(self::CAN_READ));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new PerformanceGraphPermissionVoter())->vote($this->tokenFor($credential), null, [self::CAN_READ])
        );
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new PerformanceGraphPermissionVoter())->vote($this->tokenFor($credential), null, [self::CAN_READ])
        );
    }

    private function credential(): Credential
    {
        return new Credential(
            identifier: new CredentialIdentifier('editor'),
            userId: new UserId(1),
            active: true,
        );
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
