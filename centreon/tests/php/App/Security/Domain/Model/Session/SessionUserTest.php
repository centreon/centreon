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

namespace Tests\App\Security\Domain\Model\Session;

use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\NotAnLdapUserException;
use App\Security\Domain\Exception\OwnSessionsException;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\SessionFixtures;

final class SessionUserTest extends TestCase
{
    public function testAnLdapUserMayBeSynchronized(): void
    {
        SessionFixtures::user(1, isLdap: true)->assertLdapSynchronizable();

        $this->expectNotToPerformAssertions();
    }

    public function testAUserWhoDoesNotLogInThroughLdapMayNot(): void
    {
        try {
            SessionFixtures::user(1, isLdap: false)->assertLdapSynchronizable();
            self::fail('A user who does not log in through LDAP must be refused.');
        } catch (NotAnLdapUserException $exception) {
            self::assertSame(['id' => [1]], $exception->criteria);
        }
    }

    public function testAnotherUserMayActOnTheUser(): void
    {
        SessionFixtures::user(1)->assertNotActedOnBy(new ActingUser(new UserId(2), false));

        $this->expectNotToPerformAssertions();
    }

    public function testTheUserMayNotActOnThemselves(): void
    {
        try {
            SessionFixtures::user(1)->assertNotActedOnBy(new ActingUser(new UserId(1), true));
            self::fail('A user must not act on their own sessions.');
        } catch (OwnSessionsException $exception) {
            self::assertSame(['id' => [1]], $exception->criteria);
        }
    }
}
