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

use App\MonitoringConfiguration\Application\Service\ResourceAccessRuleGuard;
use App\MonitoringConfiguration\Domain\Security\ResourceAccessRulePermissionEnum;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleResourceAccessRules;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleResourceAccessRulesValidator;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\Role;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Security\CredentialUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;

/**
 * @extends ConstraintValidatorTestCase<AccessibleResourceAccessRulesValidator>
 */
final class AccessibleResourceAccessRulesValidatorTest extends ConstraintValidatorTestCase
{
    private FakeResourceAccessRepository $resourceAccess;

    private bool $isAdmin = true;

    private bool $managesRules = false;

    protected function setUp(): void
    {
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->resourceAccess->ruleIds = [20, 21];
        $this->resourceAccess->resourceAccessRuleScope = AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId(20)]);
        parent::setUp();
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideUsersSeeingEveryRule(): iterable
    {
        yield 'an admin' => [true, false];

        yield 'a user allowed to manage the rules' => [false, true];
    }

    #[DataProvider('provideUsersSeeingEveryRule')]
    public function testAUserSeeingEveryRuleMayGiveAnyExistingRule(bool $isAdmin, bool $managesRules): void
    {
        $this->reset($isAdmin, $managesRules);

        $this->validator->validate([20, 21], new AccessibleResourceAccessRules());

        $this->assertNoViolation();
    }

    public function testAnUnknownRuleRaisesAViolationEvenForAnAdmin(): void
    {
        $constraint = new AccessibleResourceAccessRules();

        $this->validator->validate([20, 99], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAnotherUserMayGiveOnlyTheRulesTheyAreAMemberOf(): void
    {
        $this->reset(isAdmin: false, managesRules: false);
        $constraint = new AccessibleResourceAccessRules();

        $this->validator->validate([20, 21], $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testAnotherUserMayGiveARuleTheyAreAMemberOf(): void
    {
        $this->reset(isAdmin: false, managesRules: false);

        $this->validator->validate([20], new AccessibleResourceAccessRules());

        $this->assertNoViolation();
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $credential = new Credential(new CredentialIdentifier('user'), new UserId(7), active: true);
        if ($this->isAdmin) {
            $credential->assignRole(new Role('ROLE_SUPER_ADMIN'));
        }
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new CredentialUser($credential));
        $security->method('isGranted')->willReturnCallback(
            fn (mixed $attribute): bool => $this->managesRules && $attribute === ResourceAccessRulePermissionEnum::CanReadAndWrite->value,
        );

        return new AccessibleResourceAccessRulesValidator(
            $security,
            new ResourceAccessRuleGuard($this->resourceAccess, new AccessScopeResolver($this->resourceAccess)),
        );
    }

    private function reset(bool $isAdmin, bool $managesRules): void
    {
        $this->isAdmin = $isAdmin;
        $this->managesRules = $managesRules;
        $this->validator = $this->createValidator();
        $this->validator->initialize($this->context);
    }
}
