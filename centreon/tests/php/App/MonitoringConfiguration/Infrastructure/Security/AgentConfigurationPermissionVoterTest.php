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

use App\MonitoringConfiguration\Domain\Security\AgentConfigurationPermissionEnum;
use App\MonitoringConfiguration\Infrastructure\Security\AgentConfigurationPermissionVoter;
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

final class AgentConfigurationPermissionVoterTest extends TestCase
{
    private const READ_WRITE = AgentConfigurationPermissionEnum::CanReadAndWrite->value;
    private const MANAGE_CENTRAL = AgentConfigurationPermissionEnum::CanManageCentral->value;
    private const USE_EVERY_TOKEN = AgentConfigurationPermissionEnum::CanUseEveryToken->value;

    public function testItAbstainsOnAnUnrelatedAttributeAndOnAGivenPoller(): void
    {
        $voter = new AgentConfigurationPermissionVoter();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->tokenFor($this->credential()), null, ['some_other_attribute']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->tokenFor($this->credential()), 1, [self::READ_WRITE]));
    }

    public function testItDeniesWithoutAUser(): void
    {
        foreach ([self::READ_WRITE, self::MANAGE_CENTRAL, self::USE_EVERY_TOKEN] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_DENIED, (new AgentConfigurationPermissionVoter())->vote(new NullToken(), null, [$attribute]));
        }
    }

    public function testItFollowsThePermissions(): void
    {
        $voter = new AgentConfigurationPermissionVoter();
        foreach ([self::READ_WRITE, self::USE_EVERY_TOKEN] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->tokenFor($this->credential()), null, [$attribute]));

            $credential = $this->credential();
            $credential->grantPermission(new Permission($attribute));
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->tokenFor($credential), null, [$attribute]));
        }
    }

    public function testItKeepsTheCentralForSuperAdminsOnACloudPlatformOnly(): void
    {
        $editor = $this->credential();
        $editor->grantPermission(new Permission(self::READ_WRITE));

        $superAdmin = $this->credential();
        $superAdmin->assignRole(new Role('ROLE_SUPER_ADMIN'));

        $onPremise = new AgentConfigurationPermissionVoter();
        self::assertSame(VoterInterface::ACCESS_GRANTED, $onPremise->vote($this->tokenFor($editor), null, [self::MANAGE_CENTRAL]));

        $cloud = new AgentConfigurationPermissionVoter(isCloudPlatform: true);
        self::assertSame(VoterInterface::ACCESS_DENIED, $cloud->vote($this->tokenFor($editor), null, [self::MANAGE_CENTRAL]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $cloud->vote($this->tokenFor($superAdmin), null, [self::MANAGE_CENTRAL]));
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
