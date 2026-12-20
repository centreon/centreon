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

use App\Security\Application\Command\CloseUserSessionsCommand;
use App\Security\Application\Command\CloseUserSessionsCommandHandler;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Exception\SessionUserNotFoundException;
use App\Security\Domain\Model\Session\UserSession;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeSessionUserRepository;
use Tests\App\Security\Infrastructure\Double\FakeUserSessionRepository;
use Tests\App\Security\Infrastructure\Double\SessionFixtures;

final class CloseUserSessionsCommandHandlerTest extends TestCase
{
    private const ACTOR_ID = 99;

    private FakeSessionUserRepository $users;

    private FakeUserSessionRepository $sessions;

    private CloseUserSessionsCommandHandler $handler;

    protected function setUp(): void
    {
        $this->users = new FakeSessionUserRepository();
        $this->sessions = new FakeUserSessionRepository();
        $this->handler = new CloseUserSessionsCommandHandler($this->users, $this->sessions);
    }

    public function testItEndsEverySessionOfTheUserOnly(): void
    {
        $user = SessionFixtures::user(1);
        $other = SessionFixtures::user(2);
        $this->users->add($user);
        $this->users->add($other);

        $this->sessions->add(SessionFixtures::session(10, $user));
        $this->sessions->add(SessionFixtures::session(11, $other));
        $this->sessions->add(SessionFixtures::session(12, $user));

        self::assertSame(2, ($this->handler)($this->command(1)));

        self::assertSame([11], array_map(static fn (UserSession $session): int => $session->id, $this->sessions->sessions));
    }

    public function testItLeavesAUserWithoutSessionLoggedOut(): void
    {
        $this->users->add(SessionFixtures::user(1));

        self::assertSame(0, ($this->handler)($this->command(1)));

        self::assertSame([], $this->sessions->sessions);
    }

    public function testItRefusesAnUnknownUser(): void
    {
        $this->sessions->add(SessionFixtures::session(10, SessionFixtures::user(1)));

        try {
            ($this->handler)($this->command(1));
            self::fail('An unknown user must be refused.');
        } catch (SessionUserNotFoundException $exception) {
            self::assertSame(['id' => [1]], $exception->criteria);
        }

        // a session left by a deleted user is not touched
        self::assertCount(1, $this->sessions->sessions);
    }

    public function testItRefusesToEndTheSessionsOfTheActor(): void
    {
        $actor = SessionFixtures::user(self::ACTOR_ID);
        $this->users->add($actor);
        $this->sessions->add(SessionFixtures::session(10, $actor));

        try {
            ($this->handler)($this->command(self::ACTOR_ID));
            self::fail('The actor must not end their own sessions.');
        } catch (OwnSessionsException $exception) {
            self::assertSame(['id' => [self::ACTOR_ID]], $exception->criteria);
        }

        self::assertCount(1, $this->sessions->sessions);
    }

    private function command(int $userId): CloseUserSessionsCommand
    {
        return new CloseUserSessionsCommand(new UserId($userId), new ActingUser(new UserId(self::ACTOR_ID), true));
    }
}
