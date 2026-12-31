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

namespace Tests\App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Application\Command\CreateHostCategoryCommand;
use App\MonitoringConfiguration\Application\Command\CreateHostCategoryCommandHandler;
use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Event\HostCategoryCreated;
use App\MonitoringConfiguration\Domain\Exception\HostCategoryAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\HostNotFoundException;
use App\MonitoringConfiguration\Domain\Exception\HostTemplateNotFoundException;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostCategoryRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Tests\App\Shared\Double\EventBusSpy;

final class CreateHostCategoryCommandHandlerTest extends TestCase
{
    private FakeHostCategoryRepository $repository;

    private FakeHostRepository $hostRepository;

    private FakeHostTemplateRepository $hostTemplateRepository;

    private FakeResourceAccessRepository $resourceAccess;

    private EventBusSpy $eventBus;

    protected function setUp(): void
    {
        $this->repository = new FakeHostCategoryRepository();
        $this->hostRepository = new FakeHostRepository();
        $this->hostTemplateRepository = new FakeHostTemplateRepository();
        $this->resourceAccess = new FakeResourceAccessRepository();
        $this->eventBus = new EventBusSpy();

        $this->hostRepository->hosts[3] = $this->host('srv-3');
        $this->hostRepository->hosts[4] = $this->host('srv-4');
        $this->hostTemplateRepository->hostTemplates[7] = new HostTemplate(new HostTemplateId(7), new HostTemplateName('generic-host'));
    }

    public function testItStoresTheCategoryWithItsLinksAndFiresItsCreation(): void
    {
        $this->repository->nextId = 12;
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(3), new HostId(4)], HostId::class);
        $actor = TestActingUsers::restricted(5);

        $category = $this->handler()($this->command(
            actor: $actor,
            comment: new HostCategoryComment('Front'),
            activated: false,
            hostIds: [3, 4],
            hostTemplateIds: [7],
        ));

        self::assertSame([$category], $this->repository->added);
        self::assertSame(12, $category->id()->value);
        self::assertSame(['linux', 'Linux servers', 'Front', false], [
            $category->name->value, $category->alias?->value, $category->comment?->value, $category->isActivated,
        ]);
        self::assertSame([3, 4], array_map(static fn (HostId $id): int => $id->value, $category->hostIds->toArray()));
        self::assertSame([7], array_map(static fn (HostTemplateId $id): int => $id->value, $category->hostTemplateIds->toArray()));

        $events = $this->eventBus->getDispatchedEvents(HostCategoryCreated::class);
        self::assertCount(1, $events);
        self::assertSame($category, $events[0]->aggregate);
        self::assertSame(5, $events[0]->creatorId);
        self::assertEquals(new \DateTimeImmutable('2026-12-30T10:00:00+00:00'), $events[0]->firedAt);
    }

    public function testAHostOutOfTheActorScopeIsRefusedLikeAnUnknownOneOnItsField(): void
    {
        $this->resourceAccess->accessibleHostIds = new Collection([new HostId(3)], HostId::class);

        try {
            $this->handler()($this->command(actor: TestActingUsers::restricted(5), hostIds: [3, 4, 99]));
            self::fail('The hosts were accepted.');
        } catch (HostNotFoundException $exception) {
            self::assertSame(['hostIds' => [4, 99]], $exception->criteria);
        }
        $this->assertNothingWasCreated();
    }

    public function testAHostTemplateIsNotAHost(): void
    {
        try {
            $this->handler()($this->command(hostIds: [7]));
            self::fail('The host template was accepted as a host.');
        } catch (HostNotFoundException $exception) {
            self::assertSame(['hostIds' => [7]], $exception->criteria);
        }
        $this->assertNothingWasCreated();
    }

    public function testAnUnknownHostTemplateIsRefusedOnItsField(): void
    {
        try {
            $this->handler()($this->command(actor: TestActingUsers::restricted(5), hostTemplateIds: [7, 99]));
            self::fail('The host templates were accepted.');
        } catch (HostTemplateNotFoundException $exception) {
            self::assertSame(['hostTemplateIds' => [99]], $exception->criteria);
        }
        $this->assertNothingWasCreated();
    }

    public function testATakenNameIsRefused(): void
    {
        $this->repository->hostCategories[1] = new HostCategory(new HostCategoryId(1), new HostCategoryName('linux'));

        $this->expectException(HostCategoryAlreadyExistsException::class);

        try {
            $this->handler()($this->command());
        } finally {
            $this->assertNothingWasCreated();
        }
    }

    public function testAnOutOfScopeHostIsReportedBeforeATakenName(): void
    {
        $this->repository->severityNames = ['linux'];
        $this->resourceAccess->accessibleHostIds = new Collection([], HostId::class);

        $this->expectException(HostNotFoundException::class);

        $this->handler()($this->command(actor: TestActingUsers::restricted(5), hostIds: [3]));
    }

    public function testAnUnknownHostTemplateIsReportedBeforeATakenName(): void
    {
        $this->repository->severityNames = ['linux'];

        $this->expectException(HostTemplateNotFoundException::class);

        $this->handler()($this->command(hostTemplateIds: [99]));
    }

    private function assertNothingWasCreated(): void
    {
        self::assertSame([], $this->repository->added);
        self::assertTrue($this->eventBus->shouldNotHaveDispatched(HostCategoryCreated::class));
    }

    /**
     * @param list<int> $hostIds
     * @param list<int> $hostTemplateIds
     */
    private function command(
        ?ActingUser $actor = null,
        ?HostCategoryComment $comment = null,
        bool $activated = true,
        array $hostIds = [],
        array $hostTemplateIds = [],
    ): CreateHostCategoryCommand {
        return new CreateHostCategoryCommand(
            name: new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux servers'),
            actor: $actor ?? TestActingUsers::unrestricted(),
            comment: $comment,
            activated: $activated,
            hostIds: new Collection(array_map(static fn (int $id): HostId => new HostId($id), $hostIds), HostId::class),
            hostTemplateIds: new Collection(
                array_map(static fn (int $id): HostTemplateId => new HostTemplateId($id), $hostTemplateIds),
                HostTemplateId::class,
            ),
        );
    }

    private function handler(): CreateHostCategoryCommandHandler
    {
        return new CreateHostCategoryCommandHandler(
            $this->repository,
            $this->hostRepository,
            $this->hostTemplateRepository,
            new AccessScopeResolver($this->resourceAccess),
            $this->eventBus,
            new MockClock(new \DateTimeImmutable('2026-12-30T10:00:00+00:00')),
        );
    }

    private function host(string $name): Host
    {
        return new Host(
            id: null,
            name: new HostName($name),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(1),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );
    }
}
