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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceGroupRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceGroupTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ServiceGroupFixtures;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;

final class DbalServiceGroupRepositoryPollersTest extends KernelTestCase
{
    use ServiceGroupFixtures;

    private DbalServiceGroupRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalServiceGroupRepository($connection, new ServiceGroupTransformer(), new AccessScopeResolver(new FakeResourceAccessRepository()));
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testTheHostsOfItsEnabledServicesGiveTheirPollers(): void
    {
        [$pollerA, $pollerB, $pollerOfDisabledHost, $pollerOfDisabledService] = [$this->insertPoller(), $this->insertPoller(), $this->insertPoller(), $this->insertPoller()];
        $groupId = $this->insertServiceGroupRow('sg');
        $this->linkServiceGroup($groupId, $this->insertHost('a', pollerId: $pollerA), $this->insertService('HTTP'));
        $this->linkServiceGroup($groupId, $this->insertHost('b', pollerId: $pollerB), $this->insertService('HTTP'));
        $this->linkServiceGroup($groupId, $this->insertHost('off', activate: '0', pollerId: $pollerOfDisabledHost), $this->insertService('HTTP'));
        $this->linkServiceGroup($groupId, $this->insertHost('c', pollerId: $pollerOfDisabledService), $this->insertService('Disk', activate: '0'));

        self::assertSame([$pollerA, $pollerB], $this->pollerIds($groupId));
    }

    public function testADisabledGroupFlagsNothing(): void
    {
        $pollerId = $this->insertPoller();
        $groupId = $this->insertServiceGroupRow('sg', activate: '0');
        $this->linkServiceGroup($groupId, $this->insertHost('a', pollerId: $pollerId), $this->insertService('HTTP'));

        self::assertSame([], $this->pollerIds($groupId));
    }

    public function testAServiceTemplateGivesThePollersOfTheServicesInheritingIt(): void
    {
        [$directPoller, $deepPoller, $belowDisabledPoller, $deepDisabledPoller] = [$this->insertPoller(), $this->insertPoller(), $this->insertPoller(), $this->insertPoller()];
        $hostTemplateId = $this->insertHost('tpl', register: '0');
        $templateId = $this->insertService('generic', register: '0');
        $childTemplateId = $this->insertService('child', register: '0', templateId: $templateId);
        $disabledTemplateId = $this->insertService('off', register: '0', activate: '0', templateId: $templateId);
        $this->linkHostService($this->insertHost('direct', pollerId: $directPoller), $this->insertService('s1', templateId: $templateId));
        $this->linkHostService($this->insertHost('deep', pollerId: $deepPoller), $this->insertService('s2', templateId: $childTemplateId));
        $this->linkHostService($this->insertHost('below', pollerId: $belowDisabledPoller), $this->insertService('s3', templateId: $disabledTemplateId));
        $this->linkHostService($this->insertHost('deep-off', pollerId: $deepDisabledPoller), $this->insertService('s4', activate: '0', templateId: $childTemplateId));
        $groupId = $this->insertServiceGroupRow('sg');
        $this->linkServiceGroup($groupId, $hostTemplateId, $templateId);

        self::assertSame([$directPoller, $deepPoller], $this->pollerIds($groupId));
    }

    public function testAServiceInheritingTheTemplateThroughAHostGroupGivesThePollersOfItsHosts(): void
    {
        [$memberPoller, $disabledGroupPoller] = [$this->insertPoller(), $this->insertPoller()];
        $templateId = $this->insertService('generic', register: '0');
        $hostGroupId = $this->insertHostGroup('hg');
        $disabledHostGroupId = $this->insertHostGroup('hg-off', activate: '0');
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $hostGroupId, 'host_host_id' => $this->insertHost('m', pollerId: $memberPoller)]);
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $disabledHostGroupId, 'host_host_id' => $this->insertHost('n', pollerId: $disabledGroupPoller)]);
        $this->linkHostService(null, $this->insertService('s1', templateId: $templateId), $hostGroupId);
        $this->linkHostService(null, $this->insertService('s2', templateId: $templateId), $disabledHostGroupId);
        $groupId = $this->insertServiceGroupRow('sg');
        $this->linkServiceGroup($groupId, $this->insertHost('tpl', register: '0'), $templateId);

        self::assertSame([$memberPoller], $this->pollerIds($groupId));
    }

    public function testATemplateLoopEnds(): void
    {
        $pollerId = $this->insertPoller();
        $templateId = $this->insertService('a', register: '0');
        $otherTemplateId = $this->insertService('b', register: '0', templateId: $templateId);
        $this->connection->update('service', ['service_template_model_stm_id' => $otherTemplateId], ['service_id' => $templateId]);
        $this->linkHostService($this->insertHost('h', pollerId: $pollerId), $this->insertService('s', templateId: $otherTemplateId));
        $groupId = $this->insertServiceGroupRow('sg');
        $this->linkServiceGroup($groupId, $this->insertHost('tpl', register: '0'), $templateId);

        self::assertSame([$pollerId], $this->pollerIds($groupId));
    }

    public function testAnEnabledHostGroupGivesThePollersOfItsHosts(): void
    {
        [$memberPoller, $disabledGroupPoller] = [$this->insertPoller(), $this->insertPoller()];
        $hostGroupId = $this->insertHostGroup('hg');
        $disabledHostGroupId = $this->insertHostGroup('hg-off', activate: '0');
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $hostGroupId, 'host_host_id' => $this->insertHost('m', pollerId: $memberPoller)]);
        $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $disabledHostGroupId, 'host_host_id' => $this->insertHost('n', pollerId: $disabledGroupPoller)]);

        $groupId = $this->insertServiceGroupRow('sg');
        $this->linkServiceGroup($groupId, null, $this->insertService('HTTP'), $hostGroupId);
        $this->linkServiceGroup($groupId, null, $this->insertService('HTTP'), $disabledHostGroupId);

        self::assertSame([$memberPoller], $this->pollerIds($groupId));
    }

    /**
     * @return list<int>
     */
    private function pollerIds(int $serviceGroupId): array
    {
        return array_values(array_map(
            static fn (PollerId $id): int => $id->value,
            $this->repository->findPollerIdsToFlag(new ServiceGroupId($serviceGroupId))->toArray(),
        ));
    }
}
