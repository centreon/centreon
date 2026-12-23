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
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Security\AccessRulesReloadPermissionEnum;
use App\Security\Infrastructure\Security\AccessRulesReloadPermissionVoter;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class AccessRulesReloadPermissionVoterTest extends TestCase
{
    private const READ = AccessRulesReloadPermissionEnum::CanRead->value;

    public function testAbstainsOnAnUnrelatedAttribute(): void
    {
        $voter = new AccessRulesReloadPermissionVoter();

        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $voter->vote($this->tokenFor($this->credentialWithoutPermission()), null, ['some_other_attribute'])
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        $voter = new AccessRulesReloadPermissionVoter();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $voter->vote(new NullToken(), null, [self::READ])
        );
    }

    public function testDeniesWithoutThePermission(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new AccessRulesReloadPermissionVoter())->vote($this->tokenFor($this->credentialWithoutPermission()), null, [self::READ])
        );
    }

    public function testReadingDoesNotGrantWriting(): void
    {
        $voter = new AccessRulesReloadPermissionVoter();
        $credential = $this->credentialWithoutPermission();
        $credential->grantPermission(new Permission(self::READ));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->tokenFor($credential), null, [self::READ]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->tokenFor($credential), null, [AccessRulesReloadPermissionEnum::CanReadAndWrite->value]));
    }

    private function credentialWithoutPermission(): Credential
    {
        return new Credential(
            identifier: new CredentialIdentifier('actor'),
            userId: new UserId(1),
            active: true,
        );
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
