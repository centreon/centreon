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
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Domain\Security\SessionPermissionEnum;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\SessionActionVoter;
use App\Security\Infrastructure\Security\WebSessionRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Tests\App\Security\Infrastructure\Double\FakeLdapSettingsRepository;
use Tests\App\Security\Infrastructure\Double\SessionFixtures;

final class SessionActionVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{SessionActionEnum}>
     */
    public static function provideActions(): iterable
    {
        yield 'close the sessions' => [SessionActionEnum::CloseUserSessions];

        yield 'request an LDAP synchronization' => [SessionActionEnum::RequestLdapSynchronization];
    }

    public function testItAbstainsOnAnUnrelatedAttribute(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->administrator(), SessionPermissionEnum::CanRead->value));
    }

    #[DataProvider('provideActions')]
    public function testItGrantsAnAdministrator(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->administrator(), $action->value));
    }

    #[DataProvider('provideActions')]
    public function testItGrantsAUserWithThePageInReadAndWriteMode(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->editor(), $action->value));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->editor(), $action->value, subject: $this->user(2)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesAUserWithThePageInReadOnlyMode(SessionActionEnum $action): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(SessionPermissionEnum::CanRead->value));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($credential, $action->value));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($credential, $action->value, subject: $this->user(2)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesTheActionOnAnAdministratorToAnybodyButAnAdministrator(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->editor(), $action->value, subject: $this->user(2, isAdmin: true)));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->administrator(), $action->value, subject: $this->user(2, isAdmin: true)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesTheActionOnACloudAdministratorToAnybodyButAnAdministrator(SessionActionEnum $action): void
    {
        $cloudAdmin = $this->user(2, isCloudAdmin: true);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->editor(), $action->value, subject: $cloudAdmin));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->plainEditor(), $action->value, subject: $cloudAdmin));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->administrator(), $action->value, subject: $cloudAdmin));
    }

    #[DataProvider('provideActions')]
    public function testItGrantsAUserWithThePageInReadAndWriteModeWhoIsNoCloudAdministrator(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->plainEditor(), $action->value));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->plainEditor(), $action->value, subject: $this->user(2)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->plainEditor(), $action->value, subject: $this->user(2, isAdmin: true)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->plainEditor(), $action->value, subject: $this->user(1)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesAUserWithThePageInReadAndWriteModeTheActionOnThemselves(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->editor(), $action->value, subject: $this->user(1)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesAnApiTokenEvenToAnAdministrator(SessionActionEnum $action): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($this->administrator(), $action->value, ['HTTP_X_AUTH_TOKEN' => 'abc']),
        );
    }

    #[DataProvider('provideActions')]
    public function testItGrantsAnAdministratorTheActionOnAnotherUser(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->administrator(), $action->value, subject: $this->user(2)));
    }

    #[DataProvider('provideActions')]
    public function testItDeniesAnAdministratorTheActionOnThemselves(SessionActionEnum $action): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->administrator(), $action->value, subject: $this->user(1)));
    }

    public function testItDeniesTheLdapSynchronizationOfAUserWhoDoesNotLogInThroughLdap(): void
    {
        $localUser = SessionFixtures::user(2, isLdap: false);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->administrator(), SessionActionEnum::RequestLdapSynchronization->value, subject: $localUser));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->plainEditor(), SessionActionEnum::RequestLdapSynchronization->value, subject: $localUser));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->administrator(), SessionActionEnum::CloseUserSessions->value, subject: $localUser));
    }

    /**
     * @return iterable<string, array{string, SessionActionEnum, SessionUser, SessionActionRefusalEnum}>
     */
    public static function provideRefusals(): iterable
    {
        yield 'their own sessions' => ['administrator', SessionActionEnum::CloseUserSessions, SessionFixtures::user(1, isLdap: true), SessionActionRefusalEnum::OwnSessions];

        yield 'an administrator, to a user with the page in read-write mode' => [
            'plainEditor',
            SessionActionEnum::CloseUserSessions,
            SessionFixtures::user(2, isAdmin: true),
            SessionActionRefusalEnum::AdministratorSessions,
        ];

        yield 'a Cloud administrator, to a Cloud administrator' => [
            'editor',
            SessionActionEnum::RequestLdapSynchronization,
            SessionFixtures::user(2, isLdap: true, isCloudAdmin: true),
            SessionActionRefusalEnum::AdministratorSessions,
        ];

        yield 'a user who does not log in through LDAP' => [
            'administrator',
            SessionActionEnum::RequestLdapSynchronization,
            SessionFixtures::user(2, isLdap: false),
            SessionActionRefusalEnum::NotAnLdapUser,
        ];

        yield 'an administrator who does not log in through LDAP, to a user with the page in read-write mode' => [
            'editor',
            SessionActionEnum::RequestLdapSynchronization,
            SessionFixtures::user(2, isLdap: false, isAdmin: true),
            SessionActionRefusalEnum::AdministratorSessions,
        ];
    }

    #[DataProvider('provideRefusals')]
    public function testItTellsWhyItRefusesAnActionOnAUser(
        string $actor,
        SessionActionEnum $action,
        SessionUser $subject,
        SessionActionRefusalEnum $refusal,
    ): void {
        $credential = match ($actor) {
            'administrator' => $this->administrator(),
            'editor' => $this->editor(),
            default => $this->plainEditor(),
        };
        $vote = new Vote();

        $result = $this->voter([])->vote(new UsernamePasswordToken(new CredentialUser($credential), 'api'), $subject, [$action->value], $vote);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
        self::assertSame($refusal, $vote->extraData[SessionActionVoter::REFUSAL] ?? null);
        self::assertNotEmpty($vote->reasons);
    }

    public function testItDeniesEveryLdapSynchronizationWhileLdapAuthenticationIsDisabled(): void
    {
        $vote = new Vote();
        $token = new UsernamePasswordToken(new CredentialUser($this->administrator()), 'api');

        $result = $this->voter([], isLdapAuthenticationEnabled: false)
            ->vote($token, $this->user(2), [SessionActionEnum::RequestLdapSynchronization->value], $vote);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
        self::assertSame(SessionActionRefusalEnum::LdapAuthenticationDisabled, $vote->extraData[SessionActionVoter::REFUSAL] ?? null);
        self::assertNotEmpty($vote->reasons);
        // the logout does not depend on it
        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->voter([], isLdapAuthenticationEnabled: false)->vote($token, $this->user(2), [SessionActionEnum::CloseUserSessions->value]),
        );
    }

    /**
     * @return iterable<string, array{SessionUser, SessionActionRefusalEnum}>
     */
    public static function provideRefusalsBeforeTheLdapSettings(): iterable
    {
        yield 'their own sessions' => [SessionFixtures::user(1, isLdap: true), SessionActionRefusalEnum::OwnSessions];

        yield 'a user who does not log in through LDAP' => [SessionFixtures::user(2, isLdap: false), SessionActionRefusalEnum::NotAnLdapUser];
    }

    #[DataProvider('provideRefusalsBeforeTheLdapSettings')]
    public function testItTellsTheRefusalOfTheUserBeforeTheDisabledLdapAuthentication(
        SessionUser $subject,
        SessionActionRefusalEnum $refusal,
    ): void {
        $vote = new Vote();

        $this->voter([], isLdapAuthenticationEnabled: false)->vote(
            new UsernamePasswordToken(new CredentialUser($this->administrator()), 'api'),
            $subject,
            [SessionActionEnum::RequestLdapSynchronization->value],
            $vote,
        );

        self::assertSame($refusal, $vote->extraData[SessionActionVoter::REFUSAL] ?? null);
    }

    public function testItTellsNoReasonOfTheUserWhenTheViewerMayNotActAtAll(): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(SessionPermissionEnum::CanRead->value));

        $vote = new Vote();

        $this->voter([])->vote(new UsernamePasswordToken(new CredentialUser($credential), 'api'), SessionFixtures::user(1), [SessionActionEnum::CloseUserSessions->value], $vote);

        self::assertArrayNotHasKey(SessionActionVoter::REFUSAL, $vote->extraData);
    }

    public function testItAbstainsOnAnotherSubject(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->vote($this->administrator(), SessionActionEnum::CloseUserSessions->value, subject: '1'),
        );
    }

    public function testItDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter([])->vote(new NullToken(), null, [SessionActionEnum::CloseUserSessions->value]),
        );
    }

    /**
     * @param array<string, string> $server
     */
    private function vote(Credential $credential, string $attribute, array $server = [], mixed $subject = null): int
    {
        return $this->voter($server)->vote(new UsernamePasswordToken(new CredentialUser($credential), 'api'), $subject, [$attribute]);
    }

    private function user(int $id, bool $isAdmin = false, bool $isCloudAdmin = false): SessionUser
    {
        return SessionFixtures::user($id, isLdap: true, isAdmin: $isAdmin, isCloudAdmin: $isCloudAdmin);
    }

    /**
     * @param array<string, string> $server
     */
    private function voter(array $server, bool $isLdapAuthenticationEnabled = true): SessionActionVoter
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/api/administration/sessions/users/2', Request::METHOD_DELETE, server: $server));

        return new SessionActionVoter(
            new WebSessionRequest($requestStack),
            new FakeLdapSettingsRepository($isLdapAuthenticationEnabled),
        );
    }

    private function editor(): Credential
    {
        $credential = $this->plainEditor();
        // a cloud administrator escapes the resource ACL, but is no administrator
        $credential->assignRole(new Role('ROLE_CLOUD_ADMIN'));

        return $credential;
    }

    private function plainEditor(): Credential
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(SessionPermissionEnum::CanReadAndWrite->value));

        return $credential;
    }

    private function administrator(): Credential
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        return $credential;
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('actor'), userId: new UserId(1), active: true);
    }
}
