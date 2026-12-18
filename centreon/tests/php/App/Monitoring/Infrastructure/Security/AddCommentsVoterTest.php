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
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\AddCommentsInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentTargetInput;
use App\Monitoring\Infrastructure\Security\AddCommentsVoter;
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

final class AddCommentsVoterTest extends TestCase
{
    private const HOST = [12, null];
    private const SERVICE = [12, 34];

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideUnsupportedVotes(): iterable
    {
        yield 'another attribute' => [CommentPermissionEnum::CanReadAndWrite->value, self::input(self::HOST)];

        yield 'the delete action' => [CommentActionEnum::Delete->value, self::input(self::HOST)];

        yield 'another subject' => [CommentActionEnum::Add->value, new \stdClass()];
    }

    #[DataProvider('provideUnsupportedVotes')]
    public function testAbstainsOnWhatItDoesNotDecide(string $attribute, mixed $subject): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new AddCommentsVoter())->vote($this->tokenFor($this->credential(...CommentPermissionEnum::cases())), $subject, [$attribute]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(new NullToken(), self::input(self::HOST)));
    }

    /**
     * @return iterable<string, array{list<CommentPermissionEnum>, AddCommentsInput, int}>
     */
    public static function provideRights(): iterable
    {
        yield 'host, with the page and the host right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts],
            self::input(self::HOST),
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'service, with the page and the service right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentServices],
            self::input(self::SERVICE),
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'host and service, with both rights' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices],
            self::input(self::HOST, self::SERVICE),
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'host, with the service right only' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentServices],
            self::input(self::HOST),
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'service, with the host right only' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts],
            self::input(self::SERVICE),
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'host and service, without the service right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts],
            self::input(self::HOST, self::SERVICE),
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'host and service, without the host right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentServices],
            self::input(self::SERVICE, self::HOST),
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, with the page read-only' => [
            [CommentPermissionEnum::CanRead, CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices],
            self::input(self::HOST),
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, without the page' => [
            [CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices],
            self::input(self::SERVICE),
            VoterInterface::ACCESS_DENIED,
        ];
    }

    /**
     * @param list<CommentPermissionEnum> $permissions
     */
    #[DataProvider('provideRights')]
    public function testItNeedsThePageInWriteModeAndTheRightOfEachKindOfResource(array $permissions, AddCommentsInput $input, int $expected): void
    {
        self::assertSame($expected, $this->vote($this->tokenFor($this->credential(...$permissions)), $input));
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->tokenFor($credential), self::input(self::HOST, self::SERVICE)));
    }

    /**
     * @param array{int, int|null} ...$targets
     */
    private static function input(array ...$targets): AddCommentsInput
    {
        return new AddCommentsInput(
            array_values(array_map(static fn (array $target): CommentTargetInput => new CommentTargetInput(...$target), $targets)),
            'Disk replaced',
        );
    }

    private function vote(NullToken|UsernamePasswordToken $token, AddCommentsInput $input): int
    {
        return (new AddCommentsVoter())->vote($token, $input, [CommentActionEnum::Add->value]);
    }

    private function credential(CommentPermissionEnum ...$permissions): Credential
    {
        $credential = new Credential(identifier: new CredentialIdentifier('operator'), userId: new UserId(1), active: true);
        foreach ($permissions as $permission) {
            $credential->grantPermission(new Permission($permission->value));
        }

        return $credential;
    }

    private function tokenFor(Credential $credential): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new CredentialUser($credential), 'main');
    }
}
