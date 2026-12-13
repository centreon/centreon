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
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentServiceOutput;
use App\Monitoring\Infrastructure\Security\DeleteCommentVoter;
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

final class DeleteCommentVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideUnsupportedVotes(): iterable
    {
        yield 'another attribute' => [CommentPermissionEnum::CanReadAndWrite->value, self::comment('host')];

        yield 'the add action' => [CommentActionEnum::Add->value, self::comment('host')];

        yield 'another subject' => [CommentActionEnum::Delete->value, new \stdClass()];
    }

    #[DataProvider('provideUnsupportedVotes')]
    public function testAbstainsOnWhatItDoesNotDecide(string $attribute, mixed $subject): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new DeleteCommentVoter())->vote($this->tokenFor($this->credential(...CommentPermissionEnum::cases())), $subject, [$attribute]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(new NullToken(), self::comment('host')));
    }

    /**
     * @return iterable<string, array{list<CommentPermissionEnum>, 'host'|'service', int}>
     */
    public static function provideRights(): iterable
    {
        yield 'host comment, with the page and the host right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts],
            'host',
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'service comment, with the page and the service right' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentServices],
            'service',
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'host comment, with the service right only' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentServices],
            'host',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'service comment, with the host right only' => [
            [CommentPermissionEnum::CanReadAndWrite, CommentPermissionEnum::CanCommentHosts],
            'service',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, with the page read-only' => [
            [CommentPermissionEnum::CanRead, CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices],
            'host',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, without the page' => [
            [CommentPermissionEnum::CanCommentHosts, CommentPermissionEnum::CanCommentServices],
            'service',
            VoterInterface::ACCESS_DENIED,
        ];
    }

    /**
     * @param list<CommentPermissionEnum> $permissions
     * @param 'host'|'service' $resourceType
     */
    #[DataProvider('provideRights')]
    public function testItNeedsThePageInWriteModeAndTheRightOfTheKindOfResource(array $permissions, string $resourceType, int $expected): void
    {
        self::assertSame($expected, $this->vote($this->tokenFor($this->credential(...$permissions)), self::comment($resourceType)));
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->tokenFor($credential), self::comment('service')));
    }

    /**
     * @param 'host'|'service' $resourceType
     */
    private static function comment(string $resourceType): CommentResource
    {
        return new CommentResource(
            id: 5,
            resourceType: $resourceType,
            host: new CommentHostOutput(12, 'web-01'),
            service: $resourceType === 'service' ? new CommentServiceOutput(34, 'ping', 'ping') : null,
            author: 'admin',
            text: 'Disk replaced',
            entryTime: new \DateTimeImmutable('@1700000000'),
            persistent: true,
            entryType: 'user',
        );
    }

    private function vote(NullToken|UsernamePasswordToken $token, CommentResource $comment): int
    {
        return (new DeleteCommentVoter())->vote($token, $comment, [CommentActionEnum::Delete->value]);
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
