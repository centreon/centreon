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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use App\MonitoringConfiguration\Domain\Aggregate\Host\Host;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategory;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryAlias;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryComment;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryName;
use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\LinkedHostCounts;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplate;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\HostTemplateOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\RelatedHostOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\HostCategoryResourceBuilder;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory\HostCategoryResourceTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostCategoryRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostRepository;
use Tests\App\MonitoringConfiguration\Infrastructure\Double\FakeHostTemplateRepository;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class HostCategoryResourceBuilderTest extends TestCase
{
    private FakeHostCategoryRepository $hostCategoryRepository;

    private FakeHostRepository $hostRepository;

    private FakeHostTemplateRepository $hostTemplateRepository;

    private FakeResourceAccessRepository $resourceAccessRepository;

    protected function setUp(): void
    {
        $this->hostCategoryRepository = new FakeHostCategoryRepository();
        $this->hostRepository = new FakeHostRepository();
        $this->hostTemplateRepository = new FakeHostTemplateRepository();
        $this->resourceAccessRepository = new FakeResourceAccessRepository();
    }

    public function testItMapsTheOwnColumnsAndTheHostCounts(): void
    {
        $this->hostCategoryRepository->linkedHostCounts[4] = new LinkedHostCounts(enabled: 3, disabled: 1);

        $resource = $this->builder()->build(new HostCategory(
            new HostCategoryId(4),
            new HostCategoryName('linux'),
            alias: new HostCategoryAlias('Linux servers'),
            comment: new HostCategoryComment('Every distribution'),
            isActivated: false,
        ), TestActingUsers::unrestricted());

        self::assertSame(4, $resource->id);
        self::assertSame('linux', $resource->name);
        self::assertSame('Linux servers', $resource->alias);
        self::assertSame('Every distribution', $resource->comment);
        self::assertFalse($resource->activated);
        self::assertSame(3, $resource->enabledHostsCount);
        self::assertSame(1, $resource->disabledHostsCount);
        self::assertSame([], $resource->hosts);
        self::assertSame([], $resource->hostTemplates);
    }

    public function testItNamesTheHostsAndHostTemplatesOrderedByNameAndSkipsTheNamelessOnes(): void
    {
        $this->addHost(1, 'web-02');
        $this->addHost(2, 'Web-01');
        $this->hostTemplateRepository->hostTemplates[3] = new HostTemplate(new HostTemplateId(3), new HostTemplateName('linux-tpl'));
        $this->hostTemplateRepository->hostTemplates[4] = new HostTemplate(new HostTemplateId(4), new HostTemplateName('generic-tpl'));

        $resource = $this->builder()->build(
            $this->category(hostIds: [1, 2, 99], hostTemplateIds: [3, 4, 98]),
            TestActingUsers::unrestricted(),
        );

        self::assertEquals([new RelatedHostOutput(2, 'Web-01'), new RelatedHostOutput(1, 'web-02')], $resource->hosts);
        self::assertEquals([new HostTemplateOutput(4, 'generic-tpl'), new HostTemplateOutput(3, 'linux-tpl')], $resource->hostTemplates);
    }

    public function testItOrdersNumericLookingNamesAsText(): void
    {
        $this->addHost(1, '2');
        $this->addHost(2, '10');
        $this->addHost(3, '1a');

        $resource = $this->builder()->build($this->category(hostIds: [1, 2, 3]), TestActingUsers::unrestricted());

        self::assertEquals(
            [new RelatedHostOutput(2, '10'), new RelatedHostOutput(3, '1a'), new RelatedHostOutput(1, '2')],
            $resource->hosts,
        );
    }

    public function testItLeavesOutTheHostsARestrictedActorCannotSee(): void
    {
        $this->addHost(1, 'visible');
        $this->addHost(2, 'hidden');
        $this->resourceAccessRepository->accessibleHostIds = new Collection([new HostId(1)], HostId::class);

        $resource = $this->builder()->build($this->category(hostIds: [1, 2]), TestActingUsers::restricted(7));

        self::assertEquals([new RelatedHostOutput(1, 'visible')], $resource->hosts);
    }

    /**
     * @param list<int> $hostIds
     * @param list<int> $hostTemplateIds
     */
    private function category(array $hostIds = [], array $hostTemplateIds = []): HostCategory
    {
        return new HostCategory(
            new HostCategoryId(4),
            new HostCategoryName('linux'),
            hostIds: new Collection(array_map(static fn (int $id): HostId => new HostId($id), $hostIds), HostId::class),
            hostTemplateIds: new Collection(
                array_map(static fn (int $id): HostTemplateId => new HostTemplateId($id), $hostTemplateIds),
                HostTemplateId::class,
            ),
        );
    }

    private function addHost(int $id, string $name): void
    {
        $this->hostRepository->hosts[$id] = new Host(
            id: new HostId($id),
            name: new HostName($name),
            alias: null,
            address: new HostAddress('127.0.0.1'),
            activated: true,
            pollerId: new PollerId(1),
            templateIds: new Collection([], HostTemplateId::class),
            hostGroupIds: new Collection([], HostGroupId::class),
        );
    }

    private function builder(): HostCategoryResourceBuilder
    {
        return new HostCategoryResourceBuilder(
            new HostCategoryResourceTransformer(),
            $this->hostCategoryRepository,
            $this->hostRepository,
            $this->hostTemplateRepository,
            new AccessScopeResolver($this->resourceAccessRepository),
        );
    }
}
