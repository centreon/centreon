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
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeTargetInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\ScheduleDowntimesInput;
use App\Monitoring\Infrastructure\Security\ScheduleDowntimesVoter;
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

final class ScheduleDowntimesVoterTest extends TestCase
{
    private const PAGE = DowntimePermissionEnum::CanReadAndWrite;
    private const HOSTS = DowntimePermissionEnum::CanScheduleHostDowntimes;
    private const SERVICES = DowntimePermissionEnum::CanScheduleServiceDowntimes;

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideUnsupportedVotes(): iterable
    {
        yield 'another attribute' => [DowntimePermissionEnum::CanReadAndWrite->value, self::input(hosts: [12])];

        yield 'the cancel action' => [DowntimeActionEnum::Cancel->value, self::input(hosts: [12])];

        yield 'another subject' => [DowntimeActionEnum::Schedule->value, new \stdClass()];
    }

    #[DataProvider('provideUnsupportedVotes')]
    public function testAbstainsOnWhatItDoesNotDecide(string $attribute, mixed $subject): void
    {
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new ScheduleDowntimesVoter())->vote($this->tokenFor($this->credential(...DowntimePermissionEnum::cases())), $subject, [$attribute]),
        );
    }

    public function testDeniesWhenNotAuthenticatedAsACredentialUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(new NullToken(), self::input(hosts: [12])));
    }

    /**
     * @return iterable<string, array{list<DowntimePermissionEnum>, ScheduleDowntimesInput, int}>
     */
    public static function provideRights(): iterable
    {
        yield 'a host, with the page and the host right' => [[self::PAGE, self::HOSTS], self::input(hosts: [12]), VoterInterface::ACCESS_GRANTED];

        yield 'a host, with the service right only' => [[self::PAGE, self::SERVICES], self::input(hosts: [12]), VoterInterface::ACCESS_DENIED];

        yield 'a service, with the page and the service right' => [[self::PAGE, self::SERVICES], self::input(services: [[12, 34]]), VoterInterface::ACCESS_GRANTED];

        yield 'a service, with the host right only' => [[self::PAGE, self::HOSTS], self::input(services: [[12, 34]]), VoterInterface::ACCESS_DENIED];

        yield 'a host and a service, with both rights' => [[self::PAGE, self::HOSTS, self::SERVICES], self::input(hosts: [12], services: [[12, 34]]), VoterInterface::ACCESS_GRANTED];

        yield 'a host and a service, without the service right' => [[self::PAGE, self::HOSTS], self::input(hosts: [12], services: [[12, 34]]), VoterInterface::ACCESS_DENIED];

        yield 'a host group, with the host right' => [[self::PAGE, self::HOSTS], self::input(hostGroups: [3]), VoterInterface::ACCESS_GRANTED];

        yield 'a host group, with the service right only' => [[self::PAGE, self::SERVICES], self::input(hostGroups: [3]), VoterInterface::ACCESS_DENIED];

        yield 'a poller, with the host right' => [[self::PAGE, self::HOSTS], self::input(pollers: [1]), VoterInterface::ACCESS_GRANTED];

        yield 'a poller, with the service right only' => [[self::PAGE, self::SERVICES], self::input(pollers: [1]), VoterInterface::ACCESS_DENIED];

        yield 'a service group, with the service right' => [[self::PAGE, self::SERVICES], self::input(serviceGroups: [4]), VoterInterface::ACCESS_GRANTED];

        yield 'a service group, with the host right only' => [[self::PAGE, self::HOSTS], self::input(serviceGroups: [4]), VoterInterface::ACCESS_DENIED];

        // the downtime then reaches every service of the host
        yield 'a host with its services, with the host right only' => [[self::PAGE, self::HOSTS], self::input(hosts: [12], withServices: true), VoterInterface::ACCESS_DENIED];

        yield 'a host with its services, with both rights' => [[self::PAGE, self::HOSTS, self::SERVICES], self::input(hosts: [12], withServices: true), VoterInterface::ACCESS_GRANTED];

        yield 'a host group with its services, with the host right only' => [[self::PAGE, self::HOSTS], self::input(hostGroups: [3], withServices: true), VoterInterface::ACCESS_DENIED];

        yield 'a poller with its services, with the host right only' => [[self::PAGE, self::HOSTS], self::input(pollers: [1], withServices: true), VoterInterface::ACCESS_DENIED];

        yield 'both action rights, with the page read-only' => [[DowntimePermissionEnum::CanRead, self::HOSTS, self::SERVICES], self::input(hosts: [12]), VoterInterface::ACCESS_DENIED];

        yield 'both action rights, without the page' => [[self::HOSTS, self::SERVICES], self::input(services: [[12, 34]]), VoterInterface::ACCESS_DENIED];
    }

    /**
     * @param list<DowntimePermissionEnum> $permissions
     */
    #[DataProvider('provideRights')]
    public function testItNeedsThePageInWriteModeAndTheRightOfEachKindOfResourceReached(array $permissions, ScheduleDowntimesInput $input, int $expected): void
    {
        self::assertSame($expected, $this->vote($this->tokenFor($this->credential(...$permissions)), $input));
    }

    public function testGrantsASuperAdmin(): void
    {
        $credential = $this->credential();
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->tokenFor($credential), self::input(hosts: [12], services: [[12, 34]], hostGroups: [3], serviceGroups: [4], pollers: [1], withServices: true)),
        );
    }

    /**
     * @param list<int> $hosts
     * @param list<array{int, int}> $services
     * @param list<int> $hostGroups
     * @param list<int> $serviceGroups
     * @param list<int> $pollers
     */
    private static function input(
        array $hosts = [],
        array $services = [],
        array $hostGroups = [],
        array $serviceGroups = [],
        array $pollers = [],
        bool $withServices = false,
    ): ScheduleDowntimesInput {
        return new ScheduleDowntimesInput(
            resources: [
                ...array_map(static fn (int $hostId): DowntimeTargetInput => new DowntimeTargetInput($hostId), $hosts),
                ...array_map(static fn (array $service): DowntimeTargetInput => new DowntimeTargetInput(...$service), $services),
            ],
            hostGroupIds: $hostGroups,
            serviceGroupIds: $serviceGroups,
            pollerIds: $pollers,
            startTime: new \DateTimeImmutable('@1700003600'),
            endTime: new \DateTimeImmutable('@1700007200'),
            withServices: $withServices,
            comment: 'Disk replacement',
        );
    }

    private function vote(NullToken|UsernamePasswordToken $token, ScheduleDowntimesInput $input): int
    {
        return (new ScheduleDowntimesVoter())->vote($token, $input, [DowntimeActionEnum::Schedule->value]);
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
