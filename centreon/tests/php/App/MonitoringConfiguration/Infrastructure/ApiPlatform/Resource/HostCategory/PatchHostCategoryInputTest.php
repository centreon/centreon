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
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\PatchHostCategoryInput;
use App\MonitoringConfiguration\Infrastructure\Validator\AccessibleHostsValidator;
use App\MonitoringConfiguration\Infrastructure\Validator\ExistingHostTemplatesValidator;
use App\Shared\Infrastructure\ApiPlatform\CurrentRequestPayload;
use App\Shared\Infrastructure\Validator\Constraints\ExclusiveKeysValidator;
use App\Shared\Infrastructure\Validator\Constraints\NotNullWhenProvidedValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Tests\App\Shared\Double\StubConstraintValidator;

/**
 * The database-backed constraints are stubbed: their own rules are pinned by their validator tests, this one pins where
 * the input declares them.
 */
final class PatchHostCategoryInputTest extends TestCase
{
    public function testAnEmptyBodyIsAccepted(): void
    {
        self::assertSame([], $this->refusedPaths([]));
    }

    public function testEveryFieldMayBeSent(): void
    {
        self::assertSame([], $this->refusedPaths([
            'name' => ' linux servers\\',
            'alias' => 'Linux servers',
            'comment' => null,
            'activated' => false,
            'host_ids' => [1, 2],
            'host_template_ids' => [],
        ]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function provideRefusedBodies(): iterable
    {
        yield 'a null name' => [['name' => null], ['name']];

        yield 'a name left blank once normalized' => [['name' => ' \\'], ['name']];

        yield 'a name too long' => [['name' => str_repeat('n', HostCategoryName::MAX_LENGTH + 1)], ['name']];

        yield 'a name with a control character' => [['name' => "linux\nservers"], ['name']];

        yield 'a null alias' => [['alias' => null], ['alias']];

        yield 'an alias left blank once normalized' => [['alias' => '\\'], ['alias']];

        yield 'an alias too long' => [['alias' => str_repeat('a', HostCategoryAlias::MAX_LENGTH + 1)], ['alias']];

        yield 'a comment one byte too long' => [['comment' => str_repeat('é', intdiv(HostCategoryComment::MAX_BYTES + 1, 2))], ['comment']];

        yield 'an alias with a control character' => [['alias' => "Linux\tservers"], ['alias']];

        yield 'a null activation' => [['activated' => null], ['activated']];

        yield 'a host id that is not positive' => [['host_ids_to_remove' => [0]], ['hostIdsToRemove[0]']];

        yield 'a host template id that is not an integer' => [['host_template_ids_to_add' => ['x']], ['hostTemplateIdsToAdd[0]']];

        yield 'two keys of the hosts' => [['host_ids' => [1], 'host_ids_to_add' => [2]], ['hostIdsToAdd']];

        yield 'two keys of the host templates' => [['host_template_ids_to_add' => [1], 'host_template_ids_to_remove' => [2]], ['hostTemplateIdsToRemove']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $paths
     */
    #[DataProvider('provideRefusedBodies')]
    public function testARefusedValueIsReportedOnItsField(array $body, array $paths): void
    {
        self::assertSame($paths, $this->refusedPaths($body));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideLinkKeys(): iterable
    {
        yield 'the hosts replacing the list' => ['host_ids', 'hostIds', true];

        yield 'the hosts added' => ['host_ids_to_add', 'hostIdsToAdd', true];

        yield 'the hosts removed' => ['host_ids_to_remove', 'hostIdsToRemove', false];

        yield 'the host templates replacing the list' => ['host_template_ids', 'hostTemplateIds', true];

        yield 'the host templates added' => ['host_template_ids_to_add', 'hostTemplateIdsToAdd', true];

        yield 'the host templates removed' => ['host_template_ids_to_remove', 'hostTemplateIdsToRemove', false];
    }

    #[DataProvider('provideLinkKeys')]
    public function testOnlyTheLinksAddedOrReplacingTheListAreCheckedInTheDatabase(string $key, string $property, bool $checked): void
    {
        $paths = $this->refusedPaths([$key => [1]], databaseRefuses: true);

        self::assertSame($checked, in_array($property, $paths, true));
    }

    /**
     * @param array<string, mixed> $body the JSON body, whose keys are the input properties in snake case
     *
     * @return list<string>
     */
    private function refusedPaths(array $body, bool $databaseRefuses = false): array
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create(
            '/',
            Request::METHOD_PATCH,
            content: json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR),
            server: ['CONTENT_TYPE' => 'application/merge-patch+json'],
        ));
        $payload = new CurrentRequestPayload($requestStack);
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                NotNullWhenProvidedValidator::class => new NotNullWhenProvidedValidator($payload),
                ExclusiveKeysValidator::class => new ExclusiveKeysValidator($payload),
                AccessibleHostsValidator::class => new StubConstraintValidator($databaseRefuses),
                ExistingHostTemplatesValidator::class => new StubConstraintValidator($databaseRefuses),
            ]))
            ->getValidator();

        $arguments = [];
        foreach ($body as $key => $value) {
            $arguments[lcfirst(str_replace('_', '', ucwords($key, '_')))] = $value;
        }
        /** @var PatchHostCategoryInput $input */
        $input = new \ReflectionClass(PatchHostCategoryInput::class)->newInstanceArgs($arguments);

        $paths = [];
        foreach ($validator->validate($input) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
