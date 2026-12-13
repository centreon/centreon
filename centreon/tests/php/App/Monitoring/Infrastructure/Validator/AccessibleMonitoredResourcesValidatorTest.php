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

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentTargetInput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Downtime\DowntimeTargetInput;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredResources;
use App\Monitoring\Infrastructure\Validator\AccessibleMonitoredResourcesValidator;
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
 * @extends ConstraintValidatorTestCase<AccessibleMonitoredResourcesValidator>
 */
final class AccessibleMonitoredResourcesValidatorTest extends ConstraintValidatorTestCase
{
    private FakeMonitoredResourceRepository $repository;

    private ?CredentialUser $user;

    protected function setUp(): void
    {
        $this->repository = new FakeMonitoredResourceRepository();
        $this->repository->add(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1));
        $this->repository->add(new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1));
        $this->repository->add(new MonitoredResource(new MonitoredResourceId(56), 'db-01', null, pollerId: 1), inRestrictedScope: false);

        $this->user = $this->restrictedUser();

        parent::setUp();
    }

    public function testAccessibleResourcesRaiseNoViolation(): void
    {
        $this->validator->validate([new CommentTargetInput(12), new CommentTargetInput(12, 34)], new AccessibleMonitoredResources());

        $this->assertNoViolation();
    }

    public function testTheTargetsOfADowntimeAreCheckedAlike(): void
    {
        $constraint = new AccessibleMonitoredResources();
        $this->validator->validate([new DowntimeTargetInput(12, 34), new DowntimeTargetInput(56)], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
        self::assertEquals([[new MonitoredResourceId(12, 34), new MonitoredResourceId(56)]], $this->repository->lookups);
    }

    public function testAResourceListedTwiceIsLookedUpOnce(): void
    {
        $this->validator->validate([new CommentTargetInput(12, 34), new CommentTargetInput(12, 34)], new AccessibleMonitoredResources());

        $this->assertNoViolation();
        self::assertEquals([[new MonitoredResourceId(12, 34)]], $this->repository->lookups);
    }

    public function testAnUnknownResourceRaisesAViolation(): void
    {
        $constraint = new AccessibleMonitoredResources();
        $this->validator->validate([new CommentTargetInput(12), new CommentTargetInput(12, 999)], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAResourceOutsideTheScopeOfARestrictedUserRaisesAViolation(): void
    {
        $constraint = new AccessibleMonitoredResources();
        $this->validator->validate([new CommentTargetInput(12), new CommentTargetInput(56)], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
        self::assertFalse($this->repository->actors[0]->hasUnrestrictedResourceAccess());
    }

    public function testAnUnrestrictedUserIsNotScopedByAcl(): void
    {
        $credential = new Credential(new CredentialIdentifier('admin'), new UserId(1), active: true);
        $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        $this->useUser(new CredentialUser($credential));

        $this->validator->validate([new CommentTargetInput(56)], new AccessibleMonitoredResources());

        $this->assertNoViolation();
        self::assertTrue($this->repository->actors[0]->hasUnrestrictedResourceAccess());
    }

    public function testNoResourceIsLeftToTheCountConstraint(): void
    {
        $this->validator->validate([], new AccessibleMonitoredResources());

        $this->assertNoViolation();
        self::assertSame([], $this->repository->lookups);
    }

    public function testNothingIsCheckedWithoutAnAuthenticatedUser(): void
    {
        // the operation's own security refuses an anonymous call before validation
        $this->useUser(null);

        $this->validator->validate([new CommentTargetInput(999)], new AccessibleMonitoredResources());

        $this->assertNoViolation();
        self::assertSame([], $this->repository->lookups);
    }

    /**
     * @return iterable<string, array{CommentTargetInput}>
     */
    public static function provideTargetsWithInvalidIds(): iterable
    {
        yield 'host id' => [new CommentTargetInput(0)];

        yield 'service id' => [new CommentTargetInput(12, -1)];
    }

    #[DataProvider('provideTargetsWithInvalidIds')]
    public function testATargetWithAnInvalidIdIsLeftToItsOwnConstraints(CommentTargetInput $invalid): void
    {
        $this->validator->validate([new CommentTargetInput(12), $invalid], new AccessibleMonitoredResources());

        $this->assertNoViolation();
        self::assertSame([], $this->repository->lookups);
    }

    public function testItRefusesATargetOfAnotherType(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate([['host_id' => 12]], new AccessibleMonitoredResources());
    }

    public function testItRefusesAnotherConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate([new CommentTargetInput(12)], new NotBlank());
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        return new AccessibleMonitoredResourcesValidator($security, $this->repository);
    }

    private function useUser(?CredentialUser $user): void
    {
        $this->user = $user;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);
    }

    private function restrictedUser(): CredentialUser
    {
        return new CredentialUser(new Credential(new CredentialIdentifier('operator'), new UserId(7), active: true));
    }
}
