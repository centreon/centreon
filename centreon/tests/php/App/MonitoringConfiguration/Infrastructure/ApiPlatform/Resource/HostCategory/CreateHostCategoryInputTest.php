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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\CreateHostCategoryInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleHosts;
use App\MonitoringConfiguration\Infrastructure\Validator\ExistingHostTemplates;
use App\MonitoringConfiguration\Infrastructure\Validator\UniqueHostCategoryName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validation;
use Tests\App\Shared\Double\StubConstraintValidatorFactory;

/**
 * The database-backed constraints are stubbed: their own rules are pinned by their validator tests, this one pins where
 * the input declares them.
 */
final class CreateHostCategoryInputTest extends TestCase
{
    /** @var list<class-string<Constraint>> */
    private const DATABASE_BACKED = [UniqueHostCategoryName::class, AccessibleHosts::class, ExistingHostTemplates::class];

    public function testAValidInputIsAccepted(): void
    {
        self::assertSame([], $this->refusedPaths($this->input()));
    }

    public function testTheOptionalFieldsMayBeLeftEmpty(): void
    {
        self::assertSame([], $this->refusedPaths($this->input(comment: '')));
        self::assertSame([], $this->refusedPaths($this->input(comment: null)));
    }

    public function testLimitValuesAreAccepted(): void
    {
        $input = $this->input(
            name: str_repeat('n', HostCategoryName::MAX_LENGTH) . ' \\',
            alias: ' ' . str_repeat('a', HostCategoryAlias::MAX_LENGTH) . '\\',
            comment: str_repeat('c', HostCategoryComment::MAX_BYTES),
        );

        self::assertSame([], $this->refusedPaths($input));
    }

    /**
     * @return iterable<string, array{CreateHostCategoryInput, list<string>}>
     */
    public static function provideRefusedValues(): iterable
    {
        yield 'no name' => [self::input(name: null), ['name']];

        yield 'a name left blank once normalized' => [self::input(name: ' \\'), ['name']];

        yield 'a name too long' => [self::input(name: str_repeat('n', HostCategoryName::MAX_LENGTH + 1)), ['name']];

        yield 'a name with a control character' => [self::input(name: "linux\nservers"), ['name']];

        yield 'no alias' => [self::input(alias: null), ['alias']];

        yield 'an alias with a control character' => [self::input(alias: "Linux\tservers"), ['alias']];

        yield 'an alias left blank once normalized' => [self::input(alias: '\\'), ['alias']];

        yield 'an alias too long' => [self::input(alias: str_repeat('a', HostCategoryAlias::MAX_LENGTH + 1)), ['alias']];

        yield 'a comment one byte too long' => [self::input(comment: str_repeat('é', intdiv(HostCategoryComment::MAX_BYTES + 1, 2))), ['comment']];

        yield 'a host id that is not an integer' => [self::input(hostIds: ['x']), ['hostIds[0]']];

        yield 'a host id that is not positive' => [self::input(hostIds: [1, 0]), ['hostIds[1]']];

        yield 'a host template id that is not positive' => [self::input(hostTemplateIds: [-1]), ['hostTemplateIds[0]']];
    }

    /**
     * @param list<string> $paths
     */
    #[DataProvider('provideRefusedValues')]
    public function testARefusedValueIsReportedOnItsField(CreateHostCategoryInput $input, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($input));
    }

    /**
     * @return iterable<string, array{class-string<Constraint>, CreateHostCategoryInput, list<string>}>
     */
    public static function provideDatabaseBackedConstraints(): iterable
    {
        yield 'the name is unique' => [UniqueHostCategoryName::class, self::input(), ['name']];

        yield 'the hosts are accessible' => [AccessibleHosts::class, self::input(hostIds: [1]), ['hostIds']];

        yield 'the host templates exist' => [ExistingHostTemplates::class, self::input(hostTemplateIds: [1]), ['hostTemplateIds']];
    }

    /**
     * @param class-string<Constraint> $refused
     * @param list<string> $paths
     */
    #[DataProvider('provideDatabaseBackedConstraints')]
    public function testTheInputDeclaresTheDatabaseBackedConstraint(string $refused, CreateHostCategoryInput $input, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($input, refused: [$refused]));
    }

    public function testAMalformedValueIsRefusedBeforeTheDatabaseIsAsked(): void
    {
        self::assertSame(['name'], $this->refusedPaths($this->input(name: ' '), refused: [UniqueHostCategoryName::class]));
        self::assertSame(['hostIds[0]'], $this->refusedPaths($this->input(hostIds: ['x']), refused: [AccessibleHosts::class]));
        self::assertSame(['hostTemplateIds[0]'], $this->refusedPaths($this->input(hostTemplateIds: [0]), refused: [ExistingHostTemplates::class]));
    }

    /**
     * @param list<mixed> $hostIds
     * @param list<mixed> $hostTemplateIds
     */
    private static function input(
        ?string $name = 'linux',
        ?string $alias = 'Linux servers',
        ?string $comment = 'comment',
        array $hostIds = [],
        array $hostTemplateIds = [],
    ): CreateHostCategoryInput {
        /**
         * @var list<int> $hostIds
         * @var list<int> $hostTemplateIds
         */
        return new CreateHostCategoryInput(
            name: $name,
            alias: $alias,
            comment: $comment,
            hostIds: $hostIds,
            hostTemplateIds: $hostTemplateIds,
        );
    }

    /**
     * @param list<class-string<Constraint>> $refused the database-backed constraints that refuse the value
     *
     * @return list<string>
     */
    private function refusedPaths(CreateHostCategoryInput $input, array $refused = []): array
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new StubConstraintValidatorFactory(self::DATABASE_BACKED, $refused))
            ->getValidator();

        $paths = [];
        foreach ($validator->validate($input) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
