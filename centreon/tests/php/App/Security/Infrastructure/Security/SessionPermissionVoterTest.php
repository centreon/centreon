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
use App\Security\Domain\Security\SessionPermissionEnum;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\SessionPermissionVoter;
use App\Security\Infrastructure\Security\WebSessionRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class SessionPermissionVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{SessionPermissionEnum}>
     */
    public static function providePermissions(): iterable
    {
        yield 'read' => [SessionPermissionEnum::CanRead];

        yield 'read and write' => [SessionPermissionEnum::CanReadAndWrite];
    }

    public function testItAbstainsOnAnUnrelatedAttribute(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->credential(), 'can_read_images'));
    }

    #[DataProvider('providePermissions')]
    public function testItGrantsTheMatchingPermission(SessionPermissionEnum $permission): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission($permission->value));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($credential, $permission->value));
    }

    #[DataProvider('providePermissions')]
    public function testItGrantsAnAdministrator(SessionPermissionEnum $permission): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($credential, $permission->value));
    }

    public function testItDeniesWithoutThePermission(): void
    {
        $credential = $this->credential();
        $credential->grantPermission(new Permission(SessionPermissionEnum::CanRead->value));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($credential, SessionPermissionEnum::CanReadAndWrite->value));
    }

    public function testItGivesTheConnectionDetailsToAnAdministratorOnly(): void
    {
        $administrator = $this->credential();
        $administrator->assignRole(new Role('ROLE_SUPER_ADMIN'));

        $editor = $this->credential();
        $editor->grantPermission(new Permission(SessionPermissionEnum::CanReadAndWrite->value));
        $editor->assignRole(new Role('ROLE_CLOUD_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($administrator, SessionPermissionEnum::CanReadConnectionDetails->value));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($editor, SessionPermissionEnum::CanReadConnectionDetails->value));
    }

    public function testItDeniesAnApiTokenEvenToAnAdministrator(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($credential, SessionPermissionEnum::CanRead->value, ['HTTP_X_AUTH_TOKEN' => 'abc']),
        );
    }

    public function testItDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter([])->vote(new NullToken(), null, [SessionPermissionEnum::CanRead->value]),
        );
    }

    /**
     * @param array<string, string> $server
     */
    private function vote(Credential $credential, string $attribute, array $server = []): int
    {
        return $this->voter($server)->vote(new UsernamePasswordToken(new CredentialUser($credential), 'api'), null, [$attribute]);
    }

    /**
     * @param array<string, string> $server
     */
    private function voter(array $server): SessionPermissionVoter
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/api/administration/sessions', server: $server));

        return new SessionPermissionVoter(new WebSessionRequest($requestStack));
    }

    private function credential(): Credential
    {
        return new Credential(identifier: new CredentialIdentifier('viewer'), userId: new UserId(1), active: true);
    }
}
