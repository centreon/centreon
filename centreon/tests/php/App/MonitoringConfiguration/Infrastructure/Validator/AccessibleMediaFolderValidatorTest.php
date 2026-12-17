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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Validator;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolder;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleMediaFolderValidator;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Infrastructure\Security\CredentialUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeMediaFolderRepository;

/**
 * Security is a concrete class, hence its stub.
 *
 * @extends ConstraintValidatorTestCase<AccessibleMediaFolderValidator>
 */
final class AccessibleMediaFolderValidatorTest extends ConstraintValidatorTestCase
{
    private FakeMediaFolderRepository $folders;

    private ?CredentialUser $user = null;

    protected function setUp(): void
    {
        $this->folders = new FakeMediaFolderRepository();
        $this->folders->store(new MediaFolder(new MediaDirectoryId(1), new MediaDirectory('logos')));
        $this->folders->store(new MediaFolder(new MediaDirectoryId(2), new MediaDirectory('private')), inRestrictedScope: false);
        $this->folders->store(new MediaFolder(new MediaDirectoryId(3), new MediaDirectory('ppm')));

        $this->user = $this->credentialUser(isAdmin: false);
        parent::setUp();
    }

    public function testAFolderOfTheUserRaisesNoViolation(): void
    {
        $this->validator->validate(1, new AccessibleMediaFolder());

        $this->assertNoViolation();
        self::assertSame([], $this->folders->lockingReads, 'A validation never waits for the lock of a write.');
    }

    public function testAnUnknownFolderRaisesAViolation(): void
    {
        $constraint = new AccessibleMediaFolder();
        $this->validator->validate(404, $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAFolderOutOfTheUserFoldersRaisesTheSameViolation(): void
    {
        $constraint = new AccessibleMediaFolder();
        $this->validator->validate(2, $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAnAdminReachesEveryFolder(): void
    {
        $this->user = $this->credentialUser(isAdmin: true);
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);

        $this->validator->validate(2, new AccessibleMediaFolder());

        $this->assertNoViolation();
    }

    public function testASystemFolderRaisesAViolationEvenForAnAdmin(): void
    {
        $this->user = $this->credentialUser(isAdmin: true);
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);

        $constraint = new AccessibleMediaFolder();
        $this->validator->validate(3, $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAValueThatIsNotAPositiveIntegerIsLeftToTheOtherConstraints(): void
    {
        $this->validator->validate('abc', new AccessibleMediaFolder());
        $this->validator->validate(0, new AccessibleMediaFolder());
        $this->validator->validate(null, new AccessibleMediaFolder());

        $this->assertNoViolation();
    }

    public function testWithoutALoggedInUserNothingIsChecked(): void
    {
        $this->user = null;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);

        $this->validator->validate(404, new AccessibleMediaFolder());

        $this->assertNoViolation();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        return new AccessibleMediaFolderValidator($security, $this->folders);
    }

    private function credentialUser(bool $isAdmin): CredentialUser
    {
        $credential = new Credential(new CredentialIdentifier('user'), new UserId(7), active: true);
        if ($isAdmin) {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }

        return new CredentialUser($credential);
    }
}
