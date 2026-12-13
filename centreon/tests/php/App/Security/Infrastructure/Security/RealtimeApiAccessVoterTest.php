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
use App\Security\Domain\Security\ApiAccessPermissionEnum;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\RealtimeApiAccessVoter;
use App\Security\Infrastructure\Security\TokenAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class RealtimeApiAccessVoterTest extends TestCase
{
    private const ATTRIBUTE = ApiAccessPermissionEnum::CanReachRealtimeApi->value;

    public function testAbstainsOnAnotherAttribute(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new RealtimeApiAccessVoter())->vote($this->token($this->credential(), byApiToken: true), null, ['can_read_hosts']),
        );
    }

    /**
     * @return iterable<string, array{bool, bool, bool, int}>
     */
    public static function provideCallers(): iterable
    {
        yield 'an API token without the right' => [true, false, false, VoterInterface::ACCESS_DENIED];

        yield 'an API token with the right' => [true, true, false, VoterInterface::ACCESS_GRANTED];

        // as in the legacy API, an admin always has it
        yield 'an API token of an admin without the right' => [true, false, true, VoterInterface::ACCESS_GRANTED];

        yield 'the web interface without the right' => [false, false, false, VoterInterface::ACCESS_GRANTED];
    }

    #[DataProvider('provideCallers')]
    public function testVotesOnHowTheCallerAuthenticated(bool $byApiToken, bool $hasTheRight, bool $isAdmin, int $expected): void
    {
        $credential = $this->credential();
        if ($hasTheRight) {
            $credential->grantPermission(new Permission(self::ATTRIBUTE));
        }
        if ($isAdmin) {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }

        self::assertSame($expected, (new RealtimeApiAccessVoter())->vote($this->token($credential, $byApiToken), null, [self::ATTRIBUTE]));
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, (new RealtimeApiAccessVoter())->vote(new NullToken(), null, [self::ATTRIBUTE]));
    }

    private function credential(): Credential
    {
        return new Credential(new CredentialIdentifier('jdoe'), new UserId(42), active: true);
    }

    private function token(Credential $credential, bool $byApiToken): UsernamePasswordToken
    {
        $user = new CredentialUser($credential);
        $token = new UsernamePasswordToken($user, 'api', $user->getRoles());
        if ($byApiToken) {
            $token->setAttribute(TokenAuthenticator::API_TOKEN_ATTRIBUTE, true);
        }

        return $token;
    }
}
