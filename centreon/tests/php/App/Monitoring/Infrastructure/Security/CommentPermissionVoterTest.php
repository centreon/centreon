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

namespace Tests\App\Monitoring\Infrastructure\Security;

use App\Monitoring\Domain\Security\CommentActionEnum;
use App\Monitoring\Domain\Security\CommentPermissionEnum;
use App\Monitoring\Infrastructure\Security\CommentPermissionVoter;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class CommentPermissionVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnrelatedAttributes(): iterable
    {
        yield 'another permission' => ['can_read_hosts'];

        // the writes are decided by their own voters, on their subject
        yield 'a comment action' => [CommentActionEnum::Add->value];
    }

    #[DataProvider('provideUnrelatedAttributes')]
    public function testAbstainsOnAnUnrelatedAttribute(string $attribute): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new CommentPermissionVoter())->vote($this->tokenFor($this->credential()), null, [$attribute]),
        );
    }

    public function testDeniesWithoutThePermission(): void
    {
        // read-only is a distinct permission: it does not satisfy the read-write attribute
        $credential = $this->credential();
        $credential->grantPermission(new Permission(CommentPermissionEnum::CanRead->value));

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new CommentPermissionVoter())->vote($this->tokenFor($credential), null, [CommentPermissionEnum::CanReadAndWrite->value]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new CommentPermissionVoter())->vote(new NullToken(), null, [CommentPermissionEnum::CanRead->value]),
        );
    }

    /**
     * @return iterable<string, array{CommentPermissionEnum}>
     */
    public static function providePermissions(): iterable
    {
        foreach (CommentPermissionEnum::cases() as $permission) {
            yield $permission->value => [$permission];
        }
    }

    #[DataProvider('providePermissions')]
    public function testGrantsWithThePermission(CommentPermissionEnum $permission): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission($permission->value));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new CommentPermissionVoter())->vote($this->tokenFor($credential), null, [$permission->value]),
        );
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            (new CommentPermissionVoter())->vote($this->tokenFor($credential), null, [CommentPermissionEnum::CanReadAndWrite->value]),
        );
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('operator'), userId: new UserId(1), active: true);
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
