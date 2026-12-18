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
use App\Security\Infrastructure\Security\SessionAuthenticator;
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
            (new RealtimeApiAccessVoter())->vote($this->token($this->credential(), [TokenAuthenticator::API_TOKEN_ATTRIBUTE => true]), null, ['can_read_hosts']),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, bool, int}>
     */
    public static function provideCallers(): iterable
    {
        $apiToken = [TokenAuthenticator::API_TOKEN_ATTRIBUTE => true];
        $session = [SessionAuthenticator::SESSION_ATTRIBUTE => true];

        yield 'an API token without the right' => [$apiToken, false, false, VoterInterface::ACCESS_DENIED];

        yield 'an API token with the right' => [$apiToken, true, false, VoterInterface::ACCESS_GRANTED];

        // as in the legacy API, an admin always has it
        yield 'an API token of an admin without the right' => [$apiToken, false, true, VoterInterface::ACCESS_GRANTED];

        yield 'the web interface without the right' => [$session, false, false, VoterInterface::ACCESS_GRANTED];

        yield 'the web interface with the right' => [$session, true, false, VoterInterface::ACCESS_GRANTED];

        yield 'both marks without the right' => [[...$apiToken, ...$session], false, false, VoterInterface::ACCESS_DENIED];

        yield 'both marks with the right' => [[...$apiToken, ...$session], true, false, VoterInterface::ACCESS_GRANTED];

        // only a mark set to true counts: anything else is an unknown way of authenticating
        yield 'a session mark that is not true' => [[SessionAuthenticator::SESSION_ATTRIBUTE => 1], false, false, VoterInterface::ACCESS_DENIED];

        yield 'an API token mark that is not true, with the right' => [[TokenAuthenticator::API_TOKEN_ATTRIBUTE => 'true'], true, false, VoterInterface::ACCESS_DENIED];

        yield 'no mark, with the right' => [[], true, false, VoterInterface::ACCESS_DENIED];

        yield 'no mark, of an admin' => [[], false, true, VoterInterface::ACCESS_DENIED];
    }

    /**
     * @param array<string, mixed> $marks the attributes of the security token
     */
    #[DataProvider('provideCallers')]
    public function testVotesOnHowTheCallerAuthenticated(array $marks, bool $hasTheRight, bool $isAdmin, int $expected): void
    {
        $credential = $this->credential();
        if ($hasTheRight) {
            $credential->grantPermission(new Permission(self::ATTRIBUTE));
        }
        if ($isAdmin) {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }

        self::assertSame($expected, (new RealtimeApiAccessVoter())->vote($this->token($credential, $marks), null, [self::ATTRIBUTE]));
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, (new RealtimeApiAccessVoter())->vote(new NullToken(), null, [self::ATTRIBUTE]));
    }

    private function credential(): Credential
    {
        return new Credential(new CredentialIdentifier('jdoe'), new UserId(42), active: true);
    }

    /**
     * @param array<string, mixed> $marks
     */
    private function token(Credential $credential, array $marks): UsernamePasswordToken
    {
        $user = new CredentialUser($credential);
        $token = new UsernamePasswordToken($user, 'api', $user->getRoles());
        $token->setAttributes($marks);

        return $token;
    }
}
