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

namespace Tests\App\Monitoring\Infrastructure\Validator;

use App\Monitoring\Domain\Model\Resource\MonitoredGroupTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredGroups;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredGroupsValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\Monitoring\Infrastructure\Double\FakeMonitoredResourceRepository;

/**
 * @extends ConstraintValidatorTestCase<AccessibleMonitoredGroupsValidator>
 */
final class AccessibleMonitoredGroupsValidatorTest extends ConstraintValidatorTestCase
{
    private FakeMonitoredResourceRepository $repository;

    private ?CredentialUser $user;

    protected function setUp(): void
    {
        $this->repository = new FakeMonitoredResourceRepository();
        $host = new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1);
        $service = new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1);
        $hidden = new MonitoredResource(new MonitoredResourceId(56), 'db-01', null, pollerId: 2);
        $this->repository->add($host);
        $this->repository->add($service);
        $this->repository->add($hidden, inRestrictedScope: false);
        foreach ([MonitoredGroupTypeEnum::HostGroup, MonitoredGroupTypeEnum::Poller] as $type) {
            $this->repository->addMember($type, 1, $host);
            $this->repository->addMember($type, 2, $hidden);
        }
        $this->repository->addMember(MonitoredGroupTypeEnum::ServiceGroup, 1, $service);
        $this->user = new CredentialUser(new Credential(new CredentialIdentifier('operator'), new UserId(7), active: true));

        parent::setUp();
    }

    /**
     * @return iterable<string, array{MonitoredGroupTypeEnum}>
     */
    public static function provideGroupTypes(): iterable
    {
        yield 'host groups' => [MonitoredGroupTypeEnum::HostGroup];

        yield 'service groups' => [MonitoredGroupTypeEnum::ServiceGroup];

        yield 'pollers' => [MonitoredGroupTypeEnum::Poller];
    }

    #[DataProvider('provideGroupTypes')]
    public function testGroupsBringingAResourceRaiseNoViolationAndOnlyTheirIdsAreRead(MonitoredGroupTypeEnum $groupType): void
    {
        $this->validator->validate([1, 1], new AccessibleMonitoredGroups($groupType));

        $this->assertNoViolation();
        // the ids of the groups holding a resource, not their resources
        self::assertSame([['findGroupsWithMembers', $groupType, [1]]], $this->repository->groupLookups);
    }

    #[DataProvider('provideGroupTypes')]
    public function testAnUnknownGroupRaisesAViolation(MonitoredGroupTypeEnum $groupType): void
    {
        $constraint = new AccessibleMonitoredGroups($groupType);
        $this->validator->validate([1, 999], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAGroupWhoseResourcesAreAllOutsideTheScopeOfARestrictedUserRaisesAViolation(): void
    {
        $constraint = new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup);
        $this->validator->validate([2], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAnUnrestrictedUserIsNotScopedByAcl(): void
    {
        $credential = new Credential(new CredentialIdentifier('admin'), new UserId(1), active: true);
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        $this->useUser(new CredentialUser($credential));

        $this->validator->validate([2], new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::Poller));

        $this->assertNoViolation();
    }

    public function testEachKindOfGroupHasItsMessage(): void
    {
        self::assertSame(
            [
                'One or more host groups do not exist, are not accessible, or hold no accessible host.',
                'One or more service groups do not exist, are not accessible, or hold no accessible service.',
                'One or more pollers do not exist, are not accessible, or monitor no accessible host.',
            ],
            [
                (new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup))->message,
                (new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::ServiceGroup))->message,
                (new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::Poller))->message,
            ],
        );
    }

    public function testAnEmptyListIsNotLookedUp(): void
    {
        $this->validator->validate([], new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup));

        $this->assertNoViolation();
        self::assertSame([], $this->repository->groupLookups);
    }

    public function testNothingIsCheckedWithoutAnAuthenticatedUser(): void
    {
        // the operation's own security refuses an anonymous call before validation
        $this->useUser(null);

        $this->validator->validate([999], new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup));

        $this->assertNoViolation();
        self::assertSame([], $this->repository->groupLookups);
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function provideListsWithInvalidIds(): iterable
    {
        yield 'zero' => [[1, 0]];

        yield 'negative' => [[1, -3]];

        yield 'not an integer' => [[1, '2']];
    }

    /**
     * @param list<mixed> $ids
     */
    #[DataProvider('provideListsWithInvalidIds')]
    public function testAListWithAnInvalidIdIsLeftToItsOwnConstraints(array $ids): void
    {
        $this->validator->validate($ids, new AccessibleMonitoredGroups(MonitoredGroupTypeEnum::HostGroup));

        $this->assertNoViolation();
        self::assertSame([], $this->repository->groupLookups);
    }

    public function testItRefusesAnotherConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate([1], new NotBlank());
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        return new AccessibleMonitoredGroupsValidator($security, $this->repository);
    }

    private function useUser(?CredentialUser $user): void
    {
        $this->user = $user;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);
    }
}
