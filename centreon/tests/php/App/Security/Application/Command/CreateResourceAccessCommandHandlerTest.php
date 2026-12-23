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

namespace Tests\App\Security\Application\Command;

use App\Security\Application\Command\CreateResourceAccessCommand;
use App\Security\Application\Command\CreateResourceAccessCommandHandler;
use App\Security\Application\Service\ResourceAccessLinkGuard;
use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Event\ResourceAccessCreated;
use App\Security\Domain\Exception\ResourceAccessAlreadyExistsException;
use App\Security\Domain\Exception\ResourceAccessLinkNotFoundException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Tests\App\Security\Infrastructure\Double\FakeLinkedAccessGroupRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessTargetRepository;

final class CreateResourceAccessCommandHandlerTest extends ResourceAccessHandlerTestCase
{
    public function testItCreatesAResourceAccess(): void
    {
        $resourceAccess = $this->create('Operators', [11, 10, 11], new ResourceAccessTargets(['hosts' => [21, 20, 21]], ['host_groups' => true]));

        self::assertSame([10, 11], $resourceAccess->accessGroupIds);
        self::assertSame([20, 21], $resourceAccess->targets->of(ResourceAccessTargetTypeEnum::Host));
        self::assertSame([ResourceAccessTargetTypeEnum::HostGroup], $resourceAccess->targets->wholeTypes());
        self::assertSame(['add 1', 'refresh 1'], $this->repository->calls);
        self::assertTrue($this->eventBus->shouldHaveDispatched(ResourceAccessCreated::class, 1));
    }

    public function testItRefusesANameAlreadyTaken(): void
    {
        $this->store('Operators');

        $this->expectException(ResourceAccessAlreadyExistsException::class);

        $this->create('Operators');
    }

    public function testItRefusesAnUnknownAccessGroupOnItsField(): void
    {
        try {
            $this->create('Operators', [10, 98]);
            self::fail('The unknown access group should be refused.');
        } catch (ResourceAccessLinkNotFoundException $exception) {
            self::assertSame(['accessGroupIds' => [98]], $exception->criteria);
        }

        self::assertSame([], $this->repository->calls);
    }

    /**
     * @return iterable<string, array{ResourceAccessTargetTypeEnum, string}>
     */
    public static function provideTargetFields(): iterable
    {
        yield 'hosts' => [ResourceAccessTargetTypeEnum::Host, 'hostIds'];

        yield 'host groups' => [ResourceAccessTargetTypeEnum::HostGroup, 'hostGroupIds'];

        yield 'excluded hosts' => [ResourceAccessTargetTypeEnum::ExcludedHost, 'excludedHostIds'];

        yield 'service groups' => [ResourceAccessTargetTypeEnum::ServiceGroup, 'serviceGroupIds'];

        yield 'meta services' => [ResourceAccessTargetTypeEnum::MetaService, 'metaServiceIds'];

        yield 'image folders' => [ResourceAccessTargetTypeEnum::ImageFolder, 'imageFolderIds'];

        yield 'pollers' => [ResourceAccessTargetTypeEnum::Poller, 'pollerIds'];

        yield 'host categories' => [ResourceAccessTargetTypeEnum::HostCategory, 'hostCategoryIds'];

        yield 'service categories' => [ResourceAccessTargetTypeEnum::ServiceCategory, 'serviceCategoryIds'];
    }

    #[DataProvider('provideTargetFields')]
    public function testItRefusesAnUnknownTargetOnItsField(ResourceAccessTargetTypeEnum $type, string $field): void
    {
        try {
            $this->create('Operators', targets: new ResourceAccessTargets([$type->value => [20, 98]]));
            self::fail('The unknown target should be refused.');
        } catch (ResourceAccessLinkNotFoundException $exception) {
            self::assertSame([$field => [98]], $exception->criteria);
        }

        self::assertSame([], $this->repository->calls);
    }

    /**
     * @param list<int> $accessGroupIds
     */
    private function create(string $name, array $accessGroupIds = [], ResourceAccessTargets $targets = new ResourceAccessTargets()): ResourceAccess
    {
        $handler = new CreateResourceAccessCommandHandler($this->repository, new ResourceAccessLinkGuard(new FakeLinkedAccessGroupRepository([10, 11]), new FakeResourceAccessTargetRepository([20, 21])), $this->eventBus, new MockClock());

        return $handler(new CreateResourceAccessCommand(new ResourceAccessName($name), $this->actor, accessGroupIds: $accessGroupIds, targets: $targets));
    }
}
