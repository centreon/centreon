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

use App\Monitoring\Domain\Security\DowntimeActionEnum;
use App\Monitoring\Domain\Security\DowntimePermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeServiceOutput;
use App\Monitoring\Infrastructure\Security\CancelDowntimeVoter;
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

final class CancelDowntimeVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideUnsupportedVotes(): iterable
    {
        yield 'another attribute' => [DowntimePermissionEnum::CanReadAndWrite->value, self::downtime('host')];

        yield 'the schedule action' => [DowntimeActionEnum::Schedule->value, self::downtime('host')];

        yield 'another subject' => [DowntimeActionEnum::Cancel->value, new \stdClass()];
    }

    #[DataProvider('provideUnsupportedVotes')]
    public function testAbstainsOnWhatItDoesNotDecide(string $attribute, mixed $subject): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new CancelDowntimeVoter())->vote($this->tokenFor($this->credential(...DowntimePermissionEnum::cases())), $subject, [$attribute]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(new NullToken(), self::downtime('host')));
    }

    /**
     * @return iterable<string, array{list<DowntimePermissionEnum>, 'host'|'service', int}>
     */
    public static function provideRights(): iterable
    {
        yield 'host downtime, with the page and the host right' => [
            [DowntimePermissionEnum::CanReadAndWrite, DowntimePermissionEnum::CanScheduleHostDowntimes],
            'host',
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'service downtime, with the page and the service right' => [
            [DowntimePermissionEnum::CanReadAndWrite, DowntimePermissionEnum::CanScheduleServiceDowntimes],
            'service',
            VoterInterface::ACCESS_GRANTED,
        ];

        yield 'host downtime, with the service right only' => [
            [DowntimePermissionEnum::CanReadAndWrite, DowntimePermissionEnum::CanScheduleServiceDowntimes],
            'host',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'service downtime, with the host right only' => [
            [DowntimePermissionEnum::CanReadAndWrite, DowntimePermissionEnum::CanScheduleHostDowntimes],
            'service',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, with the page read-only' => [
            [DowntimePermissionEnum::CanRead, DowntimePermissionEnum::CanScheduleHostDowntimes, DowntimePermissionEnum::CanScheduleServiceDowntimes],
            'host',
            VoterInterface::ACCESS_DENIED,
        ];

        yield 'both action rights, without the page' => [
            [DowntimePermissionEnum::CanScheduleHostDowntimes, DowntimePermissionEnum::CanScheduleServiceDowntimes],
            'service',
            VoterInterface::ACCESS_DENIED,
        ];
    }

    /**
     * @param list<DowntimePermissionEnum> $permissions
     * @param 'host'|'service' $resourceType
     */
    #[DataProvider('provideRights')]
    public function testItNeedsThePageInWriteModeAndTheRightOfTheKindOfResource(array $permissions, string $resourceType, int $expected): void
    {
        self::assertSame($expected, $this->vote($this->tokenFor($this->credential(...$permissions)), self::downtime($resourceType)));
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->tokenFor($credential), self::downtime('service')));
    }

    /**
     * @param 'host'|'service' $resourceType
     */
    private static function downtime(string $resourceType): DowntimeResource
    {
        return new DowntimeResource(
            id: 5,
            resourceType: $resourceType,
            host: new DowntimeHostOutput(12, 'web-01'),
            service: $resourceType === 'service' ? new DowntimeServiceOutput(34, 'ping', 'ping') : null,
            author: 'admin',
            comment: 'Disk replacement',
            entryTime: new \DateTimeImmutable('@1700000000'),
            startTime: new \DateTimeImmutable('@1700003600'),
            endTime: new \DateTimeImmutable('@1700007200'),
            actualStartTime: null,
            actualEndTime: null,
            duration: 3600,
            fixed: true,
            status: 'scheduled',
            isRecurrent: false,
            isCancellable: true,
        );
    }

    private function vote(NullToken|UsernamePasswordToken $token, DowntimeResource $downtime): int
    {
        return (new CancelDowntimeVoter())->vote($token, $downtime, [DowntimeActionEnum::Cancel->value]);
    }

    private function credential(DowntimePermissionEnum ...$permissions): Credential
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
