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

namespace Tests\App\Security\Infrastructure\Security;

use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Security\AccessOverviewPermissionEnum;
use App\Security\Infrastructure\Security\AccessOverviewPermissionVoter;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class AccessOverviewPermissionVoterTest extends TestCase
{
    private const READ = AccessOverviewPermissionEnum::CanRead->value;

    public function testItLeavesTheOtherAttributesAlone(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->credential(), 'another_attribute'));
    }

    public function testItGrantsTheAdministrators(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($credential));
    }

    public function testItDeniesEveryoneElse(): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(self::READ));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($credential));
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new AccessOverviewPermissionVoter())->vote(new NullToken(), null, [self::READ]),
        );
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('actor'), userId: new UserId(1), active: true);
    }

    private function vote(Credential $credential, string $attribute = self::READ): int
    {
        return (new AccessOverviewPermissionVoter())
            ->vote(new UsernamePasswordToken(new CredentialUser($credential), 'main'), null, [$attribute]);
    }
}
