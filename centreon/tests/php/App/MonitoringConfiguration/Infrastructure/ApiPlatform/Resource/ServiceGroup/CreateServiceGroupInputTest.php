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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\CreateServiceGroupInput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\ServiceGroup\ServiceGroupServiceTemplateInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleResourceAccessRules;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServices;
use App\MonitoringConfiguration\Infrastructure\Validator\SelectableServiceTemplatePairs;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueServiceGroupName;
use App\Shared\Infrastructure\Validator\Constraints\WhenPlatform;
use App\Shared\Infrastructure\Validator\Constraints\WhenPlatformValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The database-backed constraints are replaced by stubs that accept, or refuse when listed: their own rules are pinned
 * by their validator tests, this one pins where the input declares them.
 */
final class CreateServiceGroupInputTest extends TestCase
{
    /** @var list<class-string<Constraint>> */
    private const DATABASE_BACKED = [
        UniqueServiceGroupName::class,
        SelectableServices::class,
        SelectableServiceTemplatePairs::class,
        AccessibleResourceAccessRules::class,
    ];

    public function testAValidInputIsAcceptedOnPremise(): void
    {
        self::assertSame([], $this->refusedPaths($this->input()));
    }

    public function testAValidInputWithARuleIsAcceptedOnCloud(): void
    {
        self::assertSame([], $this->refusedPaths($this->input(resourceAccessRuleIds: [3]), isCloudPlatform: true));
    }

    public function testTheOptionalFieldsMayBeLeftEmpty(): void
    {
        self::assertSame([], $this->refusedPaths($this->input(geoCoords: '', comment: '')));
        self::assertSame([], $this->refusedPaths($this->input(geoCoords: null, comment: null)));
    }

    public function testLimitValuesAreAccepted(): void
    {
        $input = $this->input(
            name: str_repeat('n', ServiceGroupName::MAX_LENGTH),
            alias: str_repeat('a', ServiceGroupAlias::MAX_LENGTH),
            geoCoords: '-90,180',
            comment: str_repeat('c', ServiceGroupComment::MAX_BYTES),
        );

        self::assertSame([], $this->refusedPaths($input));
    }

    /**
     * @return iterable<string, array{CreateServiceGroupInput, list<string>}>
     */
    public static function provideRefusedValues(): iterable
    {
        yield 'no name' => [self::input(name: null), ['name']];

        yield 'a blank name' => [self::input(name: '  '), ['name']];

        yield 'a name too long once trimmed' => [self::input(name: ' ' . str_repeat('n', ServiceGroupName::MAX_LENGTH + 1) . ' '), ['name']];

        yield 'a name with a control character' => [self::input(name: "web\tsg"), ['name']];

        yield 'no alias' => [self::input(alias: null), ['alias']];

        yield 'a blank alias' => [self::input(alias: ' '), ['alias']];

        yield 'an alias too long once trimmed' => [self::input(alias: str_repeat('a', ServiceGroupAlias::MAX_LENGTH + 1)), ['alias']];

        yield 'an alias with a control character' => [self::input(alias: "web\nsg"), ['alias']];

        yield 'coordinates that are not a pair' => [self::input(geoCoords: '48.8'), ['geoCoords']];

        yield 'a latitude out of range' => [self::input(geoCoords: '91,2'), ['geoCoords']];

        yield 'a comment one byte too long' => [self::input(comment: str_repeat('é', intdiv(ServiceGroupComment::MAX_BYTES + 1, 2))), ['comment']];

        yield 'a service id that is not an integer' => [self::input(serviceIds: ['x']), ['serviceIds[0]']];

        yield 'a service id that is not positive' => [self::input(serviceIds: [1, 0]), ['serviceIds[1]']];

        yield 'a template pair without host template' => [
            self::input(serviceTemplates: [new ServiceGroupServiceTemplateInput(serviceTemplateId: 2)]),
            ['serviceTemplates[0].hostTemplateId'],
        ];

        yield 'a template pair with a service template id that is not positive' => [
            self::input(serviceTemplates: [new ServiceGroupServiceTemplateInput(1, 0)]),
            ['serviceTemplates[0].serviceTemplateId'],
        ];
    }

    /**
     * @param list<string> $paths
     */
    #[DataProvider('provideRefusedValues')]
    public function testARefusedValueIsReportedOnItsField(CreateServiceGroupInput $input, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($input));
    }

    /**
     * @return iterable<string, array{class-string<Constraint>, CreateServiceGroupInput, list<string>}>
     */
    public static function provideDatabaseBackedConstraints(): iterable
    {
        yield 'the name is unique' => [UniqueServiceGroupName::class, self::input(), ['name']];

        yield 'the services are selectable' => [SelectableServices::class, self::input(serviceIds: [1]), ['serviceIds']];

        yield 'the template pairs are selectable' => [
            SelectableServiceTemplatePairs::class,
            self::input(serviceTemplates: [new ServiceGroupServiceTemplateInput(1, 2)]),
            ['serviceTemplates'],
        ];
    }

    /**
     * @param class-string<Constraint> $refused
     * @param list<string> $paths
     */
    #[DataProvider('provideDatabaseBackedConstraints')]
    public function testTheInputDeclaresTheDatabaseBackedConstraint(string $refused, CreateServiceGroupInput $input, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($input, refused: [$refused]));
    }

    public function testAMalformedValueIsRefusedBeforeTheDatabaseIsAsked(): void
    {
        self::assertSame(['name'], $this->refusedPaths($this->input(name: ''), refused: [UniqueServiceGroupName::class]));
        self::assertSame(['serviceIds[0]'], $this->refusedPaths($this->input(serviceIds: ['x']), refused: [SelectableServices::class]));
    }

    /**
     * @return iterable<string, array{list<mixed>, list<class-string<Constraint>>, list<string>}>
     */
    public static function provideCloudRules(): iterable
    {
        yield 'no rule' => [[], [], ['resourceAccessRuleIds']];

        yield 'a rule id that is not an integer' => [['x'], [], ['resourceAccessRuleIds[0]']];

        yield 'a rule id that is not positive' => [[3, 0], [], ['resourceAccessRuleIds[1]']];

        yield 'a malformed rule id, before the database is asked' => [['x'], [AccessibleResourceAccessRules::class], ['resourceAccessRuleIds[0]']];

        yield 'a rule the user may not give' => [[3], [AccessibleResourceAccessRules::class], ['resourceAccessRuleIds']];
    }

    /**
     * @param list<mixed> $ruleIds
     * @param list<class-string<Constraint>> $refused
     * @param list<string> $paths
     */
    #[DataProvider('provideCloudRules')]
    public function testOnCloudTheRulesAreMandatoryAndChecked(array $ruleIds, array $refused, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($this->input(resourceAccessRuleIds: $ruleIds), isCloudPlatform: true, refused: $refused));
    }

    /**
     * @param list<mixed> $ruleIds
     * @param list<class-string<Constraint>> $refused
     * @param list<string> $paths
     */
    #[DataProvider('provideCloudRules')]
    public function testOnPremiseTheRulesAreNotChecked(array $ruleIds, array $refused, array $paths): void
    {
        self::assertNotSame([], $paths);
        self::assertSame([], $this->refusedPaths($this->input(resourceAccessRuleIds: $ruleIds), refused: $refused));
    }

    /**
     * @param list<mixed> $serviceIds
     * @param list<ServiceGroupServiceTemplateInput> $serviceTemplates
     * @param list<mixed> $resourceAccessRuleIds
     */
    private static function input(
        ?string $name = 'web_sg',
        ?string $alias = 'Web',
        ?string $geoCoords = '48.85,2.35',
        ?string $comment = 'comment',
        array $serviceIds = [],
        array $serviceTemplates = [],
        array $resourceAccessRuleIds = [],
    ): CreateServiceGroupInput {
        /**
         * @var list<int> $serviceIds
         * @var list<int> $resourceAccessRuleIds
         */
        return new CreateServiceGroupInput(
            name: $name,
            alias: $alias,
            geoCoords: $geoCoords,
            comment: $comment,
            serviceIds: $serviceIds,
            serviceTemplates: $serviceTemplates,
            resourceAccessRuleIds: $resourceAccessRuleIds,
        );
    }

    /**
     * @param list<class-string<Constraint>> $refused the database-backed constraints that refuse the value
     *
     * @return list<string>
     */
    private function refusedPaths(CreateServiceGroupInput $input, bool $isCloudPlatform = false, array $refused = []): array
    {
        $paths = [];
        foreach ($this->validator($isCloudPlatform, $refused)->validate($input) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }

    /**
     * @param list<class-string<Constraint>> $refused
     */
    private function validator(bool $isCloudPlatform, array $refused): ValidatorInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(
                new class ($isCloudPlatform, self::DATABASE_BACKED, $refused, new ConstraintValidatorFactory()) implements ConstraintValidatorFactoryInterface {
                    /**
                     * @param list<class-string<Constraint>> $stubbed
                     * @param list<class-string<Constraint>> $refused
                     */
                    public function __construct(
                        private readonly bool $isCloudPlatform,
                        private readonly array $stubbed,
                        private readonly array $refused,
                        private readonly ConstraintValidatorFactory $defaultFactory,
                    ) {
                    }

                    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
                    {
                        if ($constraint instanceof WhenPlatform) {
                            return new WhenPlatformValidator($this->isCloudPlatform);
                        }

                        if (in_array($constraint::class, $this->stubbed, true)) {
                            $refuses = in_array($constraint::class, $this->refused, true);

                            return new class ($refuses) extends ConstraintValidator {
                                public function __construct(private readonly bool $refuses)
                                {
                                }

                                public function validate(mixed $value, Constraint $constraint): void
                                {
                                    if ($this->refuses) {
                                        $this->context->buildViolation('refused')->addViolation();
                                    }
                                }
                            };
                        }

                        return $this->defaultFactory->getInstance($constraint);
                    }
                },
            )
            ->getValidator();
    }
}
