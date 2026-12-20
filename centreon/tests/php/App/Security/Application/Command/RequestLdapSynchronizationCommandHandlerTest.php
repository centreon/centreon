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

namespace Tests\App\Security\Application\Command;

use App\Security\Application\Command\RequestLdapSynchronizationCommand;
use App\Security\Application\Command\RequestLdapSynchronizationCommandHandler;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\LdapAuthenticationDisabledException;
use App\Security\Domain\Exception\NotAnLdapUserException;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Exception\SessionUserNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeLdapSettingsRepository;
use Tests\App\Security\Infrastructure\Double\FakeSessionUserRepository;
use Tests\App\Security\Infrastructure\Double\FakeUserSessionRepository;
use Tests\App\Security\Infrastructure\Double\OperationJournal;
use Tests\App\Security\Infrastructure\Double\SessionFixtures;

final class RequestLdapSynchronizationCommandHandlerTest extends TestCase
{
    private const ACTOR_ID = 99;

    private FakeLdapSettingsRepository $ldapSettings;

    private OperationJournal $journal;

    private FakeSessionUserRepository $users;

    private FakeUserSessionRepository $sessions;

    private RequestLdapSynchronizationCommandHandler $handler;

    protected function setUp(): void
    {
        $this->ldapSettings = new FakeLdapSettingsRepository(isEnabled: true);
        $this->journal = new OperationJournal();
        $this->users = new FakeSessionUserRepository($this->journal);
        $this->sessions = new FakeUserSessionRepository($this->journal);
        $this->handler = new RequestLdapSynchronizationCommandHandler($this->ldapSettings, $this->users, $this->sessions);
    }

    public function testItFlagsTheLdapUserThenEndsTheirSessions(): void
    {
        $user = SessionFixtures::user(1, isLdap: true);
        $this->users->add($user);
        $this->sessions->add(SessionFixtures::session(10, $user));
        $this->sessions->add(SessionFixtures::session(11, SessionFixtures::user(2, isLdap: true)));

        self::assertSame(1, ($this->handler)($this->command(1)));

        self::assertSame(
            ['require LDAP synchronization of 1', 'delete the sessions of 1'],
            $this->journal->operations,
        );
        self::assertCount(1, $this->sessions->sessions);
        self::assertSame(2, $this->sessions->sessions[0]->user->id->value);
    }

    public function testItRefusesWhenLdapAuthenticationIsDisabled(): void
    {
        $this->ldapSettings->isEnabled = false;
        $this->users->add(SessionFixtures::user(1, isLdap: true));

        $this->expectException(LdapAuthenticationDisabledException::class);

        try {
            ($this->handler)($this->command(1));
        } finally {
            self::assertSame([], $this->journal->operations);
        }
    }

    public function testItRefusesAnUnknownUser(): void
    {
        $this->expectException(SessionUserNotFoundException::class);

        try {
            ($this->handler)($this->command(1));
        } finally {
            self::assertSame([], $this->journal->operations);
        }
    }

    public function testItRefusesAUserWhoDoesNotLogInThroughLdap(): void
    {
        $user = SessionFixtures::user(1, isLdap: false);
        $this->users->add($user);
        $this->sessions->add(SessionFixtures::session(10, $user));

        $this->expectException(NotAnLdapUserException::class);

        try {
            ($this->handler)($this->command(1));
        } finally {
            self::assertSame([], $this->journal->operations);
            self::assertCount(1, $this->sessions->sessions);
        }
    }

    public function testItRefusesTheSynchronizationOfTheActor(): void
    {
        $actor = SessionFixtures::user(self::ACTOR_ID, isLdap: true);
        $this->users->add($actor);
        $this->sessions->add(SessionFixtures::session(10, $actor));

        $this->expectException(OwnSessionsException::class);

        try {
            ($this->handler)($this->command(self::ACTOR_ID));
        } finally {
            self::assertSame([], $this->journal->operations);
            self::assertCount(1, $this->sessions->sessions);
        }
    }

    private function command(int $userId): RequestLdapSynchronizationCommand
    {
        return new RequestLdapSynchronizationCommand(new UserId($userId), new ActingUser(new UserId(self::ACTOR_ID), true));
    }
}
