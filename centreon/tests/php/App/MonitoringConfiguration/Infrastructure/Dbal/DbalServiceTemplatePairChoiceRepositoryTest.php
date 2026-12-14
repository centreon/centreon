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

use App\MonitoringConfiguration\Domain\Aggregate\HostTemplate\HostTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplate\ServiceTemplateId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceTemplatePairChoiceRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceTemplatePairChoiceTransformer;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class DbalServiceTemplatePairChoiceRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalServiceTemplatePairChoiceRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalServiceTemplatePairChoiceRepository($this->connection, new ServiceTemplatePairChoiceTransformer());

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItOffersEachServiceTemplateLinkedToAHostTemplateOnceByHostTemplateThenServiceTemplateName(): void
    {
        $webId = $this->insertHostTemplate("web-{$this->tag}");
        $dbId = $this->insertHostTemplate("db-{$this->tag}");
        $pingId = $this->insertServiceTemplate('Ping');
        $this->link($webId, $pingId);
        $this->link($webId, $pingId);
        $this->link($webId, $this->insertServiceTemplate('HTTP'));
        $this->link($dbId, $pingId);
        // neither a host, a service, a host group link, nor a nameless template
        $hostId = $this->insertHostTemplate("host-{$this->tag}", register: '1');
        $this->link($hostId, $pingId);
        $this->link($dbId, $this->insertServiceTemplate('Disk', register: '1'));
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}", 'hg_alias' => "hg-{$this->tag}"]);
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => (int) $this->connection->lastInsertId(), 'service_service_id' => $this->insertServiceTemplate("hg-{$this->tag}")]);
        $this->link($dbId, $this->insertServiceTemplate(null));
        $this->link($dbId, $this->insertServiceTemplate(''));
        $this->link($dbId, $this->insertServiceTemplate('   '));
        $this->link($this->insertHostTemplate(null), $this->insertServiceTemplate("{$this->tag}-x"));
        $this->link($this->insertHostTemplate(''), $this->insertServiceTemplate("{$this->tag}-y"));
        $this->link($this->insertHostTemplate('   '), $this->insertServiceTemplate("{$this->tag}-z"));
        $criteria = $this->search($this->tag);
        $all = $this->repository->findAll($criteria);
        $secondPage = $this->repository->findAll($criteria->withPagination(new Pagination(2, 2)));

        self::assertSame(["db-{$this->tag} / Ping", "web-{$this->tag} / HTTP", "web-{$this->tag} / Ping"], $this->labels($all));
        self::assertNotInstanceOf(Paginator::class, $all);
        self::assertSame(["web-{$this->tag} / Ping"], $this->labels($secondPage));
        self::assertInstanceOf(Paginator::class, $secondPage);
        self::assertSame(3, $secondPage->getTotalItems());
    }

    public function testTheSearchMatchesEitherNameAndTakesWildcardsLiterally(): void
    {
        $hostTemplateId = $this->insertHostTemplate("{$this->tag}-50%");
        $otherHostTemplateId = $this->insertHostTemplate("{$this->tag}-500");
        $this->link($hostTemplateId, $this->insertServiceTemplate('Ping'));
        $this->link($otherHostTemplateId, $this->insertServiceTemplate('Ping'));
        $this->link($otherHostTemplateId, $this->insertServiceTemplate("{$this->tag}-a_b"));
        $this->link($otherHostTemplateId, $this->insertServiceTemplate("{$this->tag}-axb"));
        $this->link($otherHostTemplateId, $this->insertServiceTemplate("{$this->tag}-c\\d"));
        $this->link($otherHostTemplateId, $this->insertServiceTemplate("{$this->tag}-cd"));

        self::assertSame(["{$this->tag}-50% / Ping"], $this->labels($this->repository->findAll($this->search("{$this->tag}-50%"))));
        self::assertSame(["{$this->tag}-500 / {$this->tag}-a_b"], $this->labels($this->repository->findAll($this->search("{$this->tag}-a_b"))));
        self::assertSame(["{$this->tag}-500 / {$this->tag}-c\\d"], $this->labels($this->repository->findAll($this->search("{$this->tag}-c\\d"))));
    }

    public function testThePairsFilterKeepsTheOfferedPairsAmongThem(): void
    {
        $webId = $this->insertHostTemplate("web-{$this->tag}");
        $dbId = $this->insertHostTemplate("db-{$this->tag}");
        $pingId = $this->insertServiceTemplate('Ping');
        $httpId = $this->insertServiceTemplate('HTTP');
        $this->link($webId, $pingId);
        $this->link($webId, $pingId);
        $this->link($dbId, $httpId);
        $this->link($webId, $httpId);

        $choices = $this->repository->findAll(ServiceTemplatePairChoiceCriteria::unscoped()->withPairs($this->pairs(
            [$webId, $pingId],
            [$dbId, $httpId],
            // not linked
            [$dbId, $pingId],
        )));

        self::assertSame(["db-{$this->tag} / HTTP", "web-{$this->tag} / Ping"], $this->labels($choices));
    }

    public function testAnEmptyPairsFilterOffersNothing(): void
    {
        $this->link($this->insertHostTemplate("web-{$this->tag}"), $this->insertServiceTemplate('Ping'));

        self::assertCount(0, $this->repository->findAll(ServiceTemplatePairChoiceCriteria::unscoped()->withPairs($this->pairs())));
    }

    /**
     * @param array{int, int} ...$pairs
     *
     * @return Collection<ServiceTemplatePair>
     */
    private function pairs(array ...$pairs): Collection
    {
        return new Collection(
            array_map(static fn (array $pair): ServiceTemplatePair => new ServiceTemplatePair(new HostTemplateId($pair[0]), new ServiceTemplateId($pair[1])), $pairs),
            ServiceTemplatePair::class,
        );
    }

    private function search(string $value): ServiceTemplatePairChoiceCriteria
    {
        return ServiceTemplatePairChoiceCriteria::unscoped()->withHostTemplateOrServiceTemplateName($value);
    }

    /**
     * @param iterable<ServiceTemplatePairChoice> $choices
     *
     * @return list<string>
     */
    private function labels(iterable $choices): array
    {
        $labels = [];
        foreach ($choices as $choice) {
            $labels[] = "{$choice->hostTemplateName} / {$choice->serviceTemplateName}";
        }

        return $labels;
    }

    private function insertHostTemplate(?string $name, string $register = '0'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertServiceTemplate(?string $description, string $register = '0'): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $hostTemplateId, int $serviceTemplateId): void
    {
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostTemplateId, 'service_service_id' => $serviceTemplateId]);
    }
}
