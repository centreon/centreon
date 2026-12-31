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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\Enum\QueryParameterTypeEnum;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Core\Common\Infrastructure\Repository\SqlMultipleBindTrait;
use Core\Host\Application\InheritanceManager;
use Core\Host\Application\Repository\ReadHostRepositoryInterface;
use Core\Macro\Application\Repository\ReadHostMacroRepositoryInterface;
use Core\Macro\Application\Repository\ReadServiceMacroRepositoryInterface;
use Core\Macro\Domain\Model\Macro;
use Core\MonitoringServer\Application\Repository\ReadMonitoringServerRepositoryInterface;
use Core\Service\Application\Repository\ReadServiceRepositoryInterface;
use Core\Service\Domain\Model\ServiceInheritance;

require_once __DIR__ . '/abstract/host.class.php';
require_once __DIR__ . '/abstract/service.class.php';

/**
 * Class
 *
 * @class Host
 */
class Host extends AbstractHost
{
    use SqlMultipleBindTrait;
    public const VERTICAL_NOTIFICATION = 1;
    public const CLOSE_NOTIFICATION = 2;
    public const CUMULATIVE_NOTIFICATION = 3;

    /**
     * Fields of a cached host still read once it is written: the name by parents, dependencies, escalations and
     * index_data; contacts, contact groups and the severity by the Anomaly Detection services inheriting them.
     */
    private const FIELDS_READ_AFTER_GENERATION = [
        'host_id' => true,
        'host_name' => true,
        'contacts' => true,
        'contact_groups' => true,
        'severity_id_for_services' => true,
    ];

    /** Number of hosts whose rows, relations, macros and services are loaded and generated together. */
    private const HOST_BATCH_SIZE = 1000;

    /** @var array */
    protected $hosts_by_name = [];

    /** @var array|null */
    protected $hosts = null;

    /** @var string */
    protected $generate_filename = 'hosts.cfg';

    /** @var string */
    protected string $object_name = 'host';

    /** @var null|PDOStatement */
    protected $stmt_hg = null;

    /** @var null|PDOStatement */
    protected $stmt_parent = null;

    /** @var null|PDOStatement */
    protected $stmt_service = null;

    /** @var null|PDOStatement */
    protected $stmt_service_sg = null;

    /** @var array */
    protected $generated_parentship = [];

    /** @var array */
    protected $generatedHosts = [];

    /**
     * @param $host_id
     *
     * @return mixed
     */
    public function getSeverityForService($host_id)
    {
        return $this->hosts[$host_id]['severity_id_for_services'];
    }

    /**
     * @param $host_id
     * @param $attr
     *
     * @return void
     */
    public function addHost($host_id, $attr = []): void
    {
        $this->hosts[$host_id] = $attr;
    }

    /**
     * @param $host
     * @param $generateConfigurationFile
     * @param Macro[] $hostTemplateMacros
     *
     * @throws LogicException
     * @throws PDOException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException
     * @return void
     */
    public function processingFromHost(&$host, $generateConfigurationFile = true, array $hostTemplateMacros = []): void
    {
        $this->getImages($host);
        $this->getHostTimezone($host);
        $this->getHostTemplates($host, $generateConfigurationFile, $hostTemplateMacros);
        $this->getHostCommands($host);
        $this->getHostPeriods($host);
        $this->getContactGroups($host);
        $this->getContacts($host);
        $this->getHostGroups($host);

        // Set HostCategories
        $hostCategory = HostCategory::getInstance($this->dependencyInjector);
        $this->insertHostInHostCategoryMembers($hostCategory, $host);
        $host['category_tags'] = $hostCategory->getIdsByHostId($host['host_id']);

        $this->getParents($host);

        $this->manageNotificationInheritance($host, $generateConfigurationFile);

    }

    /**
     * @param $host
     * @param mixed $serviceTemplateMacros
     *
     * @throws LogicException
     * @throws PDOException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException
     * @return void
     */
    public function generateFromHostId(&$host, array $hostMacros, array $hostTemplateMacros, array $serviceMacros, $serviceTemplateMacros): void
    {
        $this->processingFromHost($host, hostTemplateMacros: $hostTemplateMacros);
        $this->formatMacros($host, $hostMacros);
        $this->getSeverity($host['host_id']);
        $this->getServices($host, $serviceMacros, $serviceTemplateMacros);
        $this->getServicesByHg($host, $serviceMacros, $serviceTemplateMacros);
        $this->generateObjectInFile($host, $host['host_id']);
        $this->addGeneratedHost($host['host_id']);
    }

    /**
     * @param $pollerId
     * @param $localhost
     *
     * @throws LogicException
     * @throws PDOException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException
     * @throws Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException
     * @return void
     */
    public function generateFromPollerId($pollerId, $localhost = 0): void
    {
        // Hosts are generated by batch: only the ID and the name of every host of the poller are
        // loaded up front (the name of a parent is written with its children, whatever their batch);
        // the rows, relations, macros and services of a batch are loaded just before generating it
        // and released after, so that the memory used does not grow with the size of the poller.
        $loadHostsByBatch = is_null($this->hosts);
        if ($loadHostsByBatch) {
            $this->loadHostNames((int) $pollerId);
            $this->orderParentsFirst((int) $pollerId);
        }

        $serviceInstance = Service::getInstance($this->dependencyInjector);
        $serviceInstance->set_poller($pollerId);
        if ($loadHostsByBatch) {
            $serviceInstance->setExpectedGenerations($this->countServiceGenerations((int) $pollerId));
        }

        /** @var ReadMonitoringServerRepositoryInterface $readMonitoringServerRepository */
        $readMonitoringServerRepository = $this->kernel->getContainer()->get(ReadMonitoringServerRepositoryInterface::class);

        $isPollerEncryptionReady = $readMonitoringServerRepository->isEncryptionReady($pollerId);

        foreach (array_chunk(array_keys($this->hosts), self::HOST_BATCH_SIZE) as $hostIds) {
            if ($loadHostsByBatch) {
                $hostIds = $this->loadHostRows($hostIds);
                if ($hostIds === []) {
                    continue;
                }
                $this->preloadHostRelations($hostIds);
            }
            [
                $hostInheritanceLines,
                $hostMacrosByOwnerId,
                $serviceIdsByHost,
                $serviceInheritanceLines,
                $serviceMacrosByOwnerId,
            ] = $this->preloadInheritanceAndMacros($hostIds);
            $serviceInstance->loadServicesOfHosts($hostIds);

            foreach ($hostIds as $host_id) {
                if (! isset($this->hosts[$host_id])) {
                    continue;
                }
                $host = &$this->hosts[$host_id];
                $this->hosts_by_name[$host['host_name']] = $host_id;
                $host['host_id'] = $host_id;

                [$hostMacros, $hostTemplateMacros] = $this->resolveHostMacrosFromCache(
                    $host_id,
                    $hostInheritanceLines[$host_id] ?? [],
                    $hostMacrosByOwnerId,
                    $isPollerEncryptionReady
                );

                [$serviceMacros, $serviceTemplateMacros] = $this->resolveServiceMacrosFromCache(
                    $serviceIdsByHost[$host_id] ?? [],
                    $serviceInheritanceLines,
                    $serviceMacrosByOwnerId,
                    $isPollerEncryptionReady
                );

                $this->generateFromHostId($host, $hostMacros, $hostTemplateMacros, $serviceMacros, $serviceTemplateMacros);

                unset($host);
                $this->releaseWrittenHost($host_id);
            }
        }

        if ($localhost == 1) {
            MetaService::getInstance($this->dependencyInjector)->generateObjects();
        }

        Hostgroup::getInstance($this->dependencyInjector)->generateObjects();
        Servicegroup::getInstance($this->dependencyInjector)->generateObjects();
        Escalation::getInstance($this->dependencyInjector)->generateObjects();
        Dependency::getInstance($this->dependencyInjector)->generateObjects();
        Severity::getInstance($this->dependencyInjector)->generateObjects();
        HostCategory::getInstance($this->dependencyInjector)->generateObjects();
        ServiceCategory::getInstance($this->dependencyInjector)->generateObjects();
    }

    /**
     * @param $host_name
     *
     * @return mixed|null
     */
    public function getHostIdByHostName($host_name)
    {
        return $this->hosts_by_name[$host_name] ?? null;
    }

    /**
     * @return array
     */
    public function getGeneratedParentship()
    {
        return $this->generated_parentship;
    }

    /**
     * @param $hostId
     *
     * @return void
     */
    public function addGeneratedHost($hostId): void
    {
        $this->generatedHosts[] = $hostId;
    }

    /**
     * @return array
     */
    public function getGeneratedHosts()
    {
        return $this->generatedHosts;
    }

    /**
     * @param int $hostId
     * @return array
     */
    public function getCgAndContacts(int $hostId): array
    {
        // we pass null because it can be a meta_host with host_register = '2'
        $host = $this->getHostById($hostId, null);

        $this->getContacts($host);
        $this->getContactGroups($host);
        $this->getHostTemplates($host, false);

        $hostTplInstance = HostTemplate::getInstance($this->dependencyInjector);

        $stack = $host['htpl'];
        $loop = [];
        while (($hostTplId = array_shift($stack))) {
            if (isset($loop[$hostTplId])) {
                continue;
            }
            $loop[$hostTplId] = 1;

            $hostTplInstance->addCacheHostTpl($hostTplId);
            if (! is_null($hostTplInstance->hosts[$hostTplId])) {
                $hostTplInstance->getHostTemplates($hostTplInstance->hosts[$hostTplId], false);
                $hostTplInstance->getContactGroups($hostTplInstance->hosts[$hostTplId]);
                $hostTplInstance->getContacts($hostTplInstance->hosts[$hostTplId]);
                $stack = array_merge($hostTplInstance->hosts[$hostTplId]['htpl'], $stack);
            }
        }

        return $this->manageNotificationInheritance($host, false);
    }

    /**
     * @throws Exception
     * @return void
     */
    public function reset(): void
    {
        $this->hosts_by_name = [];
        $this->hosts = null;
        $this->generated_parentship = [];
        $this->generatedHosts = [];
        parent::reset();
    }

    /**
     * Warning: is to be run AFTER running formatMacros to not override severity export.
     *
     * @param $host_id_arg
     *
     * @throws PDOException
     * @return void
     */
    protected function getSeverity($host_id_arg)
    {
        $host_id = null;
        $loop = [];

        $severity_instance = Severity::getInstance($this->dependencyInjector);
        $severity_id = $severity_instance->getHostSeverityByHostId($host_id_arg);
        $this->hosts[$host_id_arg]['severity'] = $severity_instance->getHostSeverityById($severity_id);
        if (! is_null($this->hosts[$host_id_arg]['severity'])) {
            $macros = [
                '_CRITICALITY_LEVEL' => $this->hosts[$host_id_arg]['severity']['level'],
                '_CRITICALITY_ID' => $this->hosts[$host_id_arg]['severity']['hc_id'],
                'severity' => $this->hosts[$host_id_arg]['severity']['hc_id'],
            ];

            $this->hosts[$host_id_arg]['macros'] = array_merge(
                $this->hosts[$host_id_arg]['macros'] ?? [],
                $macros
            );
        }

        $hosts_tpl = &HostTemplate::getInstance($this->dependencyInjector)->hosts;
        $stack = $this->hosts[$host_id_arg]['htpl'];
        while ((is_null($severity_id) && (! is_null($stack) && ($host_id = array_shift($stack))))) {
            if (isset($loop[$host_id])) {
                continue;
            }
            $loop[$host_id] = 1;
            if (isset($hosts_tpl[$host_id]['severity_id'])) {
                $severity_id = $hosts_tpl[$host_id]['severity_id'];
                break;
            }
            if (isset($hosts_tpl[$host_id]['severity_id_from_below'])) {
                $severity_id = $hosts_tpl[$host_id]['severity_id_from_below'];
                break;
            }

            $stack2 = $hosts_tpl[$host_id]['htpl'];
            while ((is_null($severity_id) && (! is_null($stack2) && ($host_id2 = array_shift($stack2))))) {
                if (isset($loop[$host_id2])) {
                    continue;
                }
                $loop[$host_id2] = 1;

                if (isset($hosts_tpl[$host_id2]['severity_id'])) {
                    $severity_id = $hosts_tpl[$host_id2]['severity_id'];
                    break;
                }
                $stack2 = array_merge($hosts_tpl[$host_id2]['htpl'] ?? [], $stack2);
            }

            if ($severity_id) {
                $hosts_tpl[$host_id]['severity_id_from_below'] = $severity_id;
            }
        }

        // For applied on services without severity
        $this->hosts[$host_id_arg]['severity_id_for_services'] = $severity_instance->getHostSeverityById($severity_id);
    }

    /**
     * Index macros by owner ID. Each macro is keyed by its position in the original list,
     * so that the original order can be restored when collecting macros of several owners.
     *
     * @param Macro[] $macros
     *
     * @return array<int, array<int, Macro>>
     */
    private function indexMacrosByOwnerId(array $macros): array
    {
        $macrosByOwnerId = [];
        $position = 0;
        foreach ($macros as $macro) {
            $macrosByOwnerId[$macro->getOwnerId()][$position++] = $macro;
        }

        return $macrosByOwnerId;
    }

    /**
     * Collect the macros belonging to the given owners, in their original order.
     *
     * @param array<int, array<int, Macro>> $macrosByOwnerId Macros indexed by owner ID
     * @param int[] $ownerIds
     *
     * @return Macro[]
     */
    private function collectMacrosOfOwners(array $macrosByOwnerId, array $ownerIds): array
    {
        $macros = [];
        foreach ($ownerIds as $ownerId) {
            $macros += $macrosByOwnerId[$ownerId] ?? [];
        }
        ksort($macros);

        return array_values($macros);
    }

    /**
     * Resolve host macros using pre-loaded data.
     *
     * @param int $hostId
     * @param int[] $inheritanceLine Pre-computed inheritance line
     * @param array<int, array<int, Macro>> $hostMacrosByOwnerId All host macros pre-loaded in bulk, indexed by owner ID
     * @param bool $isPollerEncryptionReady
     *
     * @return array{Macro[], Macro[]}
     */
    private function resolveHostMacrosFromCache(
        int $hostId,
        array $inheritanceLine,
        array $hostMacrosByOwnerId,
        bool $isPollerEncryptionReady,
    ): array {
        $existingHostMacros = $this->collectMacrosOfOwners(
            $hostMacrosByOwnerId,
            array_merge([$hostId], $inheritanceLine)
        );

        array_walk(
            $existingHostMacros,
            fn (Macro &$macro, int|string $key, bool $isPollerEncryptionReady) => $macro->setShouldBeEncrypted($isPollerEncryptionReady),
            $isPollerEncryptionReady
        );

        $directMacros = array_values(array_filter(
            $existingHostMacros,
            fn (Macro $macro) => $macro->getOwnerId() === $hostId
        ));

        $allTemplateMacros = array_values(array_filter(
            $existingHostMacros,
            fn (Macro $macro) => $macro->getOwnerId() !== $hostId
        ));

        return [$directMacros, $allTemplateMacros];
    }

    /**
     * Resolve service macros using pre-loaded data.
     *
     * @param int[] $serviceIds Services linked to this host
     * @param array<int, int[]> $serviceInheritanceLines Pre-computed per-service
     * @param array<int, array<int, Macro>> $serviceMacrosByOwnerId All service macros pre-loaded in bulk, indexed by owner ID
     * @param bool $isPollerEncryptionReady
     *
     * @return array{Macro[], Macro[]}
     */
    private function resolveServiceMacrosFromCache(
        array $serviceIds,
        array $serviceInheritanceLines,
        array $serviceMacrosByOwnerId,
        bool $isPollerEncryptionReady,
    ): array {
        $serviceMacros = [];
        $serviceTemplateMacros = [];

        foreach ($serviceIds as $serviceId) {
            $inheritanceLine = $serviceInheritanceLines[$serviceId] ?? [];

            $existingMacros = $this->collectMacrosOfOwners(
                $serviceMacrosByOwnerId,
                array_merge([$serviceId], $inheritanceLine)
            );

            [$directMacros, $indirectMacros] = Macro::resolveInheritance($existingMacros, $inheritanceLine, $serviceId);
            $serviceMacros = array_merge($serviceMacros, array_values($directMacros));

            $allTemplateMacros = array_filter(
                $existingMacros,
                fn (Macro $macro): bool => $macro->getOwnerId() !== $serviceId
            );
            $serviceTemplateMacros = array_merge($serviceTemplateMacros, array_values($allTemplateMacros));
        }

        array_walk(
            $serviceMacros,
            fn (Macro &$macro, int|string $key, bool $isPollerEncryptionReady) => $macro->setShouldBeEncrypted($isPollerEncryptionReady),
            $isPollerEncryptionReady
        );
        array_walk(
            $serviceTemplateMacros,
            fn (Macro &$macro, int|string $key, bool $isPollerEncryptionReady) => $macro->setShouldBeEncrypted($isPollerEncryptionReady),
            $isPollerEncryptionReady
        );

        return [$serviceMacros, $serviceTemplateMacros];
    }

    /**
     * Load for a batch of hosts, in a few queries, the template inheritance lines and the macros of
     * these hosts and of their services, and the services of each host (direct and through host
     * groups), instead of running these queries host by host and service by service.
     *
     * @param list<int> $hostIds
     *
     * @return array{
     *     0: array<int, int[]>,
     *     1: array<int, array<int, Macro>>,
     *     2: array<int, int[]>,
     *     3: array<int, int[]>,
     *     4: array<int, array<int, Macro>>
     * } host inheritance lines, host macros by owner ID, service IDs by host, service inheritance
     *   lines, service macros by owner ID
     */
    private function preloadInheritanceAndMacros(array $hostIds): array
    {
        $container = $this->kernel->getContainer();
        /** @var ReadHostRepositoryInterface $readHostRepository */
        $readHostRepository = $container->get(ReadHostRepositoryInterface::class);
        /** @var ReadHostMacroRepositoryInterface $readHostMacroRepository */
        $readHostMacroRepository = $container->get(ReadHostMacroRepositoryInterface::class);
        /** @var ReadServiceRepositoryInterface $readServiceRepository */
        $readServiceRepository = $container->get(ReadServiceRepositoryInterface::class);
        /** @var ReadServiceMacroRepositoryInterface $readServiceMacroRepository */
        $readServiceMacroRepository = $container->get(ReadServiceMacroRepositoryInterface::class);

        $allHostParents = $readHostRepository->findParentsByHostIds($hostIds);

        $hostInheritanceLines = [];
        $allHostAndTemplateIds = [];
        foreach ($hostIds as $hostId) {
            $inheritanceLine = InheritanceManager::findInheritanceLine($hostId, $allHostParents[$hostId] ?? []);
            $hostInheritanceLines[$hostId] = $inheritanceLine;
            $allHostAndTemplateIds[] = $hostId;
            array_push($allHostAndTemplateIds, ...$inheritanceLine);
        }
        unset($allHostParents);
        $allHostAndTemplateIds = array_values(array_unique($allHostAndTemplateIds));

        $hostMacrosByOwnerId = $this->indexMacrosByOwnerId(
            $readHostMacroRepository->findByHostIds($allHostAndTemplateIds)
        );
        unset($allHostAndTemplateIds);

        $serviceIdsByHostDirect = $readServiceRepository->findServiceIdsLinkedToHostIds($hostIds);
        $serviceIdsByHostHg = $readServiceRepository->findServiceIdsLinkedToHostsThroughHostGroups($hostIds);

        $serviceIdsByHost = [];
        $allUniqueServiceIds = [];
        foreach ($hostIds as $hostId) {
            $merged = array_values(array_unique(array_merge(
                $serviceIdsByHostDirect[$hostId] ?? [],
                $serviceIdsByHostHg[$hostId] ?? []
            )));
            $serviceIdsByHost[$hostId] = $merged;
            foreach ($merged as $serviceId) {
                $allUniqueServiceIds[$serviceId] = true;
            }
        }
        unset($serviceIdsByHostDirect, $serviceIdsByHostHg);
        $allUniqueServiceIds = array_keys($allUniqueServiceIds);

        $allServiceParents = $readServiceRepository->findParentsByServiceIds($allUniqueServiceIds);

        $serviceInheritanceLines = [];
        $allServiceAndTemplateIds = [];
        foreach ($allUniqueServiceIds as $serviceId) {
            $inheritanceLine = ServiceInheritance::createInheritanceLine(
                $serviceId,
                $allServiceParents[$serviceId] ?? []
            );
            $serviceInheritanceLines[$serviceId] = $inheritanceLine;
            $allServiceAndTemplateIds[] = $serviceId;
            array_push($allServiceAndTemplateIds, ...$inheritanceLine);
        }
        unset($allServiceParents, $allUniqueServiceIds);
        $allServiceAndTemplateIds = array_values(array_unique($allServiceAndTemplateIds));

        $serviceMacrosByOwnerId = $allServiceAndTemplateIds !== []
            ? $this->indexMacrosByOwnerId($readServiceMacroRepository->findByServiceIds(...$allServiceAndTemplateIds))
            : [];

        return [
            $hostInheritanceLines,
            $hostMacrosByOwnerId,
            $serviceIdsByHost,
            $serviceInheritanceLines,
            $serviceMacrosByOwnerId,
        ];
    }

    /**
     * Load the ID and the name of every host of the poller: the generation reads the name of any
     * host (parents, dependencies, escalations, index_data), while the rest of a host row is only
     * read when generating its own batch.
     *
     * @throws Throwable
     */
    private function loadHostNames(int $pollerId): void
    {
        // We use host_register = 1 because we don't want _Module_* hosts
        $this->hosts = $this->backend_instance->db->fetchAllAssociativeIndexed(
            <<<'SQL'
                SELECT host.host_id, host.host_name
                FROM ns_host_relation, host
                WHERE ns_host_relation.nagios_server_id = :serverId
                    AND ns_host_relation.host_host_id = host.host_id
                    AND host.host_activate = '1' AND host.host_register = '1'
                SQL,
            QueryParameters::create([QueryParameter::int('serverId', $pollerId)])
        );
    }

    /**
     * Put each host after its parents, so that the batch of a parent is loaded before or with the batch
     * of its children: a parent deleted during the export is then dropped before any child is written
     * with it, instead of leaving a child that refers to a host missing from the configuration.
     * Hosts keep their order otherwise. Parents on another poller are not written, so they do not
     * count; a cycle of parents, which Engine refuses anyway, is cut where it is met.
     *
     * @throws Throwable
     */
    private function orderParentsFirst(int $pollerId): void
    {
        $parentIdsByHostId = [];
        $links = $this->backend_instance->db->iterateNumeric(
            <<<'SQL'
                SELECT hhr.host_host_id, hhr.host_parent_hp_id
                FROM host_hostparent_relation hhr
                INNER JOIN ns_host_relation nhr ON nhr.host_host_id = hhr.host_host_id
                WHERE nhr.nagios_server_id = :pollerId
                ORDER BY hhr.host_host_id, hhr.host_parent_hp_id
                SQL,
            QueryParameters::create([QueryParameter::int('pollerId', $pollerId)])
        );
        foreach ($links as [$hostId, $parentId]) {
            if (isset($this->hosts[$hostId], $this->hosts[$parentId])) {
                $parentIdsByHostId[(int) $hostId][] = (int) $parentId;
            }
        }
        if ($parentIdsByHostId === []) {
            return;
        }

        $orderedHosts = [];
        $visitedHostIds = [];
        foreach (array_keys($this->hosts) as $firstHostId) {
            // Depth-first, without recursion: a long chain of parents must not hit the call depth limit.
            $pendingHostIds = [$firstHostId];
            while ($pendingHostIds !== []) {
                $hostId = end($pendingHostIds);
                if (! isset($visitedHostIds[$hostId])) {
                    $visitedHostIds[$hostId] = true;
                    foreach (array_reverse($parentIdsByHostId[$hostId] ?? []) as $parentId) {
                        if (! isset($visitedHostIds[$parentId])) {
                            $pendingHostIds[] = $parentId;
                        }
                    }

                    continue;
                }
                array_pop($pendingHostIds);
                if (! isset($orderedHosts[$hostId])) {
                    $orderedHosts[$hostId] = $this->hosts[$hostId];
                }
            }
        }
        $this->hosts = $orderedHosts;
    }

    /**
     * The host and its services are written: free the memory held by the rest of its row.
     */
    private function releaseWrittenHost(int $hostId): void
    {
        $this->hosts[$hostId] = array_intersect_key($this->hosts[$hostId], self::FIELDS_READ_AFTER_GENERATION);
    }

    /**
     * Replace the ID and name loaded by loadHostNames() with the whole row of each host of a batch.
     * The hosts and names of the poller stay those read by loadHostNames(), as parents already
     * written in earlier batches refer to them: a host disabled, moved or renamed since then is
     * still exported as it was, and only a deleted host is dropped (before any of its children is
     * written, see orderParentsFirst()).
     *
     * @param list<int> $hostIds
     *
     * @throws Throwable
     * @return list<int> IDs of the hosts kept
     */
    private function loadHostRows(array $hostIds): array
    {
        ['parameters' => $parameters, 'placeholderList' => $placeholders] = $this->createMultipleBindParameters(
            $hostIds,
            'hostId',
            QueryParameterTypeEnum::INTEGER,
        );
        $rows = $this->backend_instance->db->fetchAllAssociativeIndexed(
            <<<SQL
                SELECT {$this->attributes_select}
                FROM host
                    LEFT JOIN extended_host_information ON extended_host_information.host_host_id = host.host_id
                WHERE host.host_id IN ({$placeholders})
                SQL,
            QueryParameters::create($parameters)
        );
        $keptHostIds = [];
        foreach ($hostIds as $hostId) {
            if (isset($rows[$hostId])) {
                $this->hosts[$hostId] = ['host_name' => $this->hosts[$hostId]['host_name']] + $rows[$hostId];
                $keptHostIds[] = $hostId;
            } else {
                unset($this->hosts[$hostId]);
            }
        }

        return $keptHostIds;
    }

    /**
     * Load for a batch of hosts the relations the generation reads host by host (templates, contacts,
     * contact groups, categories, host groups, parents, services), with one query per relation
     * instead of one per host and relation. Each relation is stored under the key its per-host
     * reader already checks before querying, so the readers skip their query; hosts without any
     * relation get an empty list.
     *
     * @param list<int> $hostIds
     *
     * @throws Throwable
     */
    private function preloadHostRelations(array $hostIds): void
    {
        $relations = [
            // key in $host => query returning (host_host_id, value) for the hosts of the batch,
            // with the same filters and order as the per-host query it replaces; a query without
            // order is sorted anyway, so that two exports of the same configuration are identical.
            // Like those queries, they do not check the poller again: a host moved during the export
            // is still exported with its relations, as read at the start.
            'htpl' => 'SELECT htr.host_host_id, htr.host_tpl_id
                FROM host_template_relation htr
                WHERE htr.host_host_id IN ({hostIds})
                ORDER BY htr.host_host_id, htr.`order` ASC',
            'contacts_cache' => "SELECT chr.host_host_id, chr.contact_id
                FROM contact_host_relation chr
                INNER JOIN contact ON contact.contact_id = chr.contact_id AND contact.contact_activate = '1'
                WHERE chr.host_host_id IN ({hostIds})
                ORDER BY chr.host_host_id, chr.contact_id",
            'contact_groups_cache' => "SELECT cghr.host_host_id, cghr.contactgroup_cg_id
                FROM contactgroup_host_relation cghr
                INNER JOIN contactgroup cg ON cg.cg_id = cghr.contactgroup_cg_id AND cg.cg_activate = '1'
                WHERE cghr.host_host_id IN ({hostIds})
                ORDER BY cghr.host_host_id, cghr.contactgroup_cg_id",
            'hostCategories' => 'SELECT hcr.host_host_id, hcr.hostcategories_hc_id
                FROM hostcategories_relation hcr
                WHERE hcr.host_host_id IN ({hostIds})
                ORDER BY hcr.host_host_id, hcr.hostcategories_hc_id',
            'hg' => "SELECT hgr.host_host_id, hgr.hostgroup_hg_id
                FROM hostgroup_relation hgr
                INNER JOIN hostgroup hg ON hg.hg_id = hgr.hostgroup_hg_id AND hg.hg_activate = '1'
                WHERE hgr.host_host_id IN ({hostIds})
                ORDER BY hgr.host_host_id, hgr.hgr_id",
            'parents_cache' => 'SELECT hhr.host_host_id, hhr.host_parent_hp_id
                FROM host_hostparent_relation hhr
                WHERE hhr.host_host_id IN ({hostIds})
                ORDER BY hhr.host_host_id, hhr.host_parent_hp_id',
            'services_cache' => 'SELECT hsr.host_host_id, hsr.service_service_id
                FROM host_service_relation hsr
                WHERE hsr.host_host_id IN ({hostIds}) AND hsr.service_service_id IS NOT NULL
                ORDER BY hsr.host_host_id, hsr.hsr_id',
            // STRAIGHT_JOIN and FORCE INDEX: see DbReadServiceRepository::findServiceIdsLinkedToHostsThroughHostGroups().
            'services_hg_cache' => 'SELECT STRAIGHT_JOIN hgr.host_host_id, hsr.service_service_id
                FROM hostgroup_relation hgr
                INNER JOIN host_service_relation hsr FORCE INDEX (hostgroup_index)
                    ON hsr.hostgroup_hg_id = hgr.hostgroup_hg_id
                WHERE hgr.host_host_id IN ({hostIds})
                ORDER BY hgr.host_host_id, hsr.hsr_id',
        ];

        $db = $this->backend_instance->db;
        ['parameters' => $parameters, 'placeholderList' => $placeholders] = $this->createMultipleBindParameters(
            $hostIds,
            'hostId',
            QueryParameterTypeEnum::INTEGER,
        );
        $queryParameters = QueryParameters::create($parameters);
        foreach ($relations as $key => $query) {
            foreach ($hostIds as $hostId) {
                $this->hosts[$hostId][$key] = [];
            }

            foreach ($db->iterateNumeric(str_replace('{hostIds}', $placeholders, $query), $queryParameters) as $row) {
                if (isset($this->hosts[$row[0]])) {
                    $this->hosts[$row[0]][$key][] = $row[1];
                }
            }
        }
    }

    /**
     * Number of times each service may be generated for the poller: once per link between a host of
     * the poller and the service, direct or through a host group. Counted for the whole poller before
     * the first batch, without building an array of the links. A link that does not lead to a
     * generation only delays the release of the row.
     *
     * @throws Throwable
     * @return array<int, int> number of generations by service ID
     */
    private function countServiceGenerations(int $pollerId): array
    {
        $linksQueries = [
            'SELECT hsr.host_host_id, hsr.service_service_id
                FROM host_service_relation hsr
                INNER JOIN ns_host_relation nhr ON nhr.host_host_id = hsr.host_host_id
                WHERE nhr.nagios_server_id = :pollerId AND hsr.service_service_id IS NOT NULL',
            // STRAIGHT_JOIN and FORCE INDEX: see DbReadServiceRepository::findServiceIdsLinkedToHostsThroughHostGroups().
            'SELECT STRAIGHT_JOIN hgr.host_host_id, hsr.service_service_id
                FROM ns_host_relation nhr
                INNER JOIN hostgroup_relation hgr ON hgr.host_host_id = nhr.host_host_id
                INNER JOIN host_service_relation hsr FORCE INDEX (hostgroup_index)
                    ON hsr.hostgroup_hg_id = hgr.hostgroup_hg_id
                WHERE nhr.nagios_server_id = :pollerId',
        ];
        $queryParameters = QueryParameters::create([QueryParameter::int('pollerId', $pollerId)]);
        $generations = [];
        foreach ($linksQueries as $query) {
            foreach ($this->backend_instance->db->iterateNumeric($query, $queryParameters) as $row) {
                if (isset($this->hosts[$row[0]])) {
                    $generations[(int) $row[1]] = ($generations[(int) $row[1]] ?? 0) + 1;
                }
            }
        }

        return $generations;
    }

    /**
     * @param $host
     *
     * @throws PDOException
     * @return void
     */
    private function getHostGroups(&$host): void
    {
        $host['group_tags'] ??= [];

        if (! isset($host['hg'])) {
            if (is_null($this->stmt_hg)) {
                $this->stmt_hg = $this->backend_instance->db->prepare(
                    "SELECT hostgroup_hg_id
                    FROM hostgroup_relation hgr, hostgroup hg
                    WHERE host_host_id = :host_id AND hg.hg_id = hgr.hostgroup_hg_id AND hg.hg_activate = '1'"
                );
            }
            $this->stmt_hg->bindParam(':host_id', $host['host_id'], PDO::PARAM_INT);
            $this->stmt_hg->execute();
            $host['hg'] = $this->stmt_hg->fetchAll(PDO::FETCH_COLUMN);
        }

        $hostgroup = Hostgroup::getInstance($this->dependencyInjector);
        foreach ($host['hg'] as $hostGroupId) {
            $host['group_tags'][] = $hostGroupId;
            $hostgroup->addHostInHg($hostGroupId, $host['host_id'], $host['host_name']);
        }
    }

    /**
     * @param $host
     *
     * @throws PDOException
     * @return void
     */
    private function getParents(&$host): void
    {
        if (isset($host['parents_cache'])) {
            $host['parents'] = [];
            foreach ($host['parents_cache'] as $parent_id) {
                if (isset($this->hosts[$parent_id])) {
                    $host['parents'][] = $this->hosts[$parent_id]['host_name'];
                }
            }

            return;
        }
        if (is_null($this->stmt_parent)) {
            $this->stmt_parent = $this->backend_instance->db->prepare('SELECT
                    host_parent_hp_id
                FROM host_hostparent_relation
                WHERE host_host_id = :host_id
                ');
        }
        $this->stmt_parent->bindParam(':host_id', $host['host_id'], PDO::PARAM_INT);
        $this->stmt_parent->execute();
        $result = $this->stmt_parent->fetchAll(PDO::FETCH_COLUMN);

        $host['parents'] = [];
        foreach ($result as $parent_id) {
            if (isset($this->hosts[$parent_id])) {
                $host['parents'][] = $this->hosts[$parent_id]['host_name'];
            }
        }
    }

    /**
     * @param $host
     * @param Macro[] $serviceMacros
     *
     * @throws PDOException
     * @return void
     */
    private function getServices(&$host, array $serviceMacros, array $serviceTemplateMacros): void
    {
        if (! isset($host['services_cache'])) {
            if (is_null($this->stmt_service)) {
                $this->stmt_service = $this->backend_instance->db->prepare('SELECT
                        service_service_id
                    FROM host_service_relation
                    WHERE host_host_id = :host_id AND service_service_id IS NOT NULL
                    ');
            }
            $this->stmt_service->bindParam(':host_id', $host['host_id'], PDO::PARAM_INT);
            $this->stmt_service->execute();
            $host['services_cache'] = $this->stmt_service->fetchAll(PDO::FETCH_COLUMN);
        }

        $service = Service::getInstance($this->dependencyInjector);
        foreach ($host['services_cache'] as $service_id) {
            $service->generateFromServiceId(
                hostId: $host['host_id'],
                hostName: $host['host_name'],
                serviceId: $service_id,
                serviceMacros: $serviceMacros,
                serviceTemplateMacros: $serviceTemplateMacros
            );
        }
    }

    /**
     * @param $host
     *
     * @throws PDOException
     * @return int|void
     */
    private function getServicesByHg(&$host, array $serviceMacros, array $serviceTemplateMacros)
    {
        if (count($host['hg']) == 0) {
            return 1;
        }
        if (! isset($host['services_hg_cache'])) {
            if (is_null($this->stmt_service_sg)) {
                $query = 'SELECT service_service_id FROM host_service_relation '
                    . 'JOIN hostgroup_relation ON (hostgroup_relation.hostgroup_hg_id = '
                    . 'host_service_relation.hostgroup_hg_id) WHERE hostgroup_relation.host_host_id = :host_id';
                $this->stmt_service_sg = $this->backend_instance->db->prepare($query);
            }
            $this->stmt_service_sg->bindParam(':host_id', $host['host_id'], PDO::PARAM_INT);
            $this->stmt_service_sg->execute();
            $host['services_hg_cache'] = $this->stmt_service_sg->fetchAll(PDO::FETCH_COLUMN);
        }

        $service = Service::getInstance($this->dependencyInjector);
        foreach ($host['services_hg_cache'] as $service_id) {
            $service->generateFromServiceId(
                hostId: $host['host_id'],
                hostName: $host['host_name'],
                serviceId: $service_id,
                byHg: 1,
                serviceMacros: $serviceMacros,
                serviceTemplateMacros: $serviceTemplateMacros
            );
        }
    }

    /**
     * @param array $host (passing by Reference)
     * @return array
     */
    private function manageCumulativeInheritance(array &$host): array
    {
        $results = ['cg' => [], 'contact' => []];

        $hostsTpl = HostTemplate::getInstance($this->dependencyInjector)->hosts;
        foreach ($host['htpl'] as $hostIdTopLevel) {
            $stack = [$hostIdTopLevel];
            $loop = [];
            if (! isset($hostsTpl[$hostIdTopLevel]['contacts_computed_cache'])) {
                $contacts = [];
                $cg = [];
                while (($hostId = array_shift($stack))) {
                    if (isset($loop[$hostId]) || ! isset($hostsTpl[$hostId])) {
                        continue;
                    }
                    $loop[$hostId] = 1;
                    // if notifications_enabled is disabled. We don't go in branch
                    if (
                        ! is_null($hostsTpl[$hostId]['notifications_enabled'])
                        && (int) $hostsTpl[$hostId]['notifications_enabled'] === 0
                    ) {
                        continue;
                    }

                    if (count($hostsTpl[$hostId]['contact_groups_cache']) > 0) {
                        $cg = array_merge($cg, $hostsTpl[$hostId]['contact_groups_cache']);
                    }
                    if (count($hostsTpl[$hostId]['contacts_cache']) > 0) {
                        $contacts = array_merge($contacts, $hostsTpl[$hostId]['contacts_cache']);
                    }

                    $stack = array_merge($hostsTpl[$hostId]['htpl'], $stack);
                }

                $hostsTpl[$hostIdTopLevel]['contacts_computed_cache'] = array_unique($contacts);
                $hostsTpl[$hostIdTopLevel]['contact_groups_computed_cache'] = array_unique($cg);
            }

            $results['cg'] = array_merge(
                $results['cg'],
                $hostsTpl[$hostIdTopLevel]['contact_groups_computed_cache']
            );
            $results['contact'] = array_merge(
                $results['contact'],
                $hostsTpl[$hostIdTopLevel]['contacts_computed_cache']
            );
        }

        $results['cg'] = array_unique(array_merge($results['cg'], $host['contact_groups_cache']), SORT_NUMERIC);
        $results['contact'] = array_unique(array_merge($results['contact'], $host['contacts_cache']), SORT_NUMERIC);

        return $results;
    }

    /**
     * @param array $host (passing by Reference)
     * @param string $attribute
     * @return array
     */
    private function manageCloseInheritance(array &$host, string $attribute): array
    {
        if (count($host[$attribute . '_cache']) > 0) {
            return $host[$attribute . '_cache'];
        }

        $hostsTpl = HostTemplate::getInstance($this->dependencyInjector)->hosts;
        foreach ($host['htpl'] as $hostIdTopLevel) {
            $stack = [$hostIdTopLevel];
            $loop = [];
            if (! isset($hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache'])) {
                $hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache'] = [];

                while (($hostId = array_shift($stack))) {
                    if (isset($loop[$hostId])) {
                        continue;
                    }
                    $loop[$hostId] = 1;

                    if (
                        ! is_null($hostsTpl[$hostId]['notifications_enabled'])
                        && (int) $hostsTpl[$hostId]['notifications_enabled'] === 0
                    ) {
                        continue;
                    }

                    if (count($hostsTpl[$hostId][$attribute . '_cache']) > 0) {
                        $hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache']
                            = $hostsTpl[$hostId][$attribute . '_cache'];
                        break;
                    }

                    $stack = array_merge($hostsTpl[$hostId]['htpl'], $stack);
                }
            }

            if (count($hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache']) > 0) {
                return $hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache'];
            }
        }

        return [];
    }

    /**
     * @param array $host
     * @param string $attribute
     * @param string $attributeAdditive
     * @return array
     */
    private function manageVerticalInheritance(array &$host, string $attribute, string $attributeAdditive): array
    {
        $results = $host[$attribute . '_cache'];
        if (
            count($results) > 0
            && (is_null($host[$attributeAdditive]) || $host[$attributeAdditive] != 1)
        ) {
            return $results;
        }

        $hostsTpl = HostTemplate::getInstance($this->dependencyInjector)->hosts;
        $hostIdCache = null;
        foreach ($host['htpl'] as $hostIdTopLevel) {
            $computedCache = [];
            if (! isset($hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache'])) {
                $stack = [[$hostIdTopLevel, 1]];
                $loop = [];
                $currentLevelCatch = null;
                while (([$hostId, $level] = array_shift($stack))) {
                    if (! is_null($currentLevelCatch) && $currentLevelCatch >= $level) {
                        break;
                    }
                    if (isset($loop[$hostId])) {
                        continue;
                    }
                    $loop[$hostId] = 1;

                    if (
                        ! is_null($hostsTpl[$hostId]['notifications_enabled'])
                        && (int) $hostsTpl[$hostId]['notifications_enabled'] === 0
                    ) {
                        continue;
                    }

                    if (count($hostsTpl[$hostId][$attribute . '_cache']) > 0) {
                        $computedCache = array_merge($computedCache, $hostsTpl[$hostId][$attribute . '_cache']);
                        $currentLevelCatch = $level;
                        if (
                            is_null($hostsTpl[$hostId][$attributeAdditive])
                            || $hostsTpl[$hostId][$attributeAdditive] != 1
                        ) {
                            break;
                        }
                    }

                    foreach (array_reverse($hostsTpl[$hostId]['htpl']) as $htplId) {
                        array_unshift($stack, [$htplId, $level + 1]);
                    }
                }

                $hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache'] = array_unique($computedCache);
            }

            if (count($hostsTpl[$hostIdTopLevel][$attribute . '_computed_cache']) > 0) {
                $hostIdCache = $hostIdTopLevel;
                break;
            }
        }

        if (! is_null($hostIdCache)) {
            $results = array_unique(
                array_merge($results, $hostsTpl[$hostIdCache][$attribute . '_computed_cache']),
                SORT_NUMERIC
            );
        }

        return $results;
    }

    /**
     * @param array $host
     * @param array $cg
     */
    private function setContactGroups(array &$host, array $cg = []): void
    {
        $cgInstance = Contactgroup::getInstance($this->dependencyInjector);
        $cgResult = '';
        $cgResultAppend = '';
        foreach ($cg as $cgId) {
            $tmp = $cgInstance->generateFromCgId($cgId);
            if (! is_null($tmp)) {
                $cgResult .= $cgResultAppend . $tmp;
                $cgResultAppend = ',';
            }
        }
        if ($cgResult != '') {
            $host['contact_groups'] = $cgResult;
        }
    }

    /**
     * @param array $host
     * @param array $contacts
     */
    private function setContacts(array &$host, array $contacts = []): void
    {
        $contactInstance = Contact::getInstance($this->dependencyInjector);
        $contactResult = '';
        $contactResultAppend = '';
        foreach ($contacts as $contactId) {
            $tmp = $contactInstance->generateFromContactId($contactId);
            if (! is_null($tmp)) {
                $contactResult .= $contactResultAppend . $tmp;
                $contactResultAppend = ',';
            }
        }
        if ($contactResult != '') {
            $host['contacts'] = $contactResult;
        }
    }

    /**
     * @param array $host
     * @param bool $generate
     * @return array
     */
    private function manageNotificationInheritance(array &$host, bool $generate = true): array
    {
        $results = ['cg' => [], 'contact' => []];

        if (! is_null($host['notifications_enabled']) && (int) $host['notifications_enabled'] === 0) {
            return $results;
        }

        $mode = $this->getInheritanceMode();

        if ($mode === self::CUMULATIVE_NOTIFICATION) {
            $results = $this->manageCumulativeInheritance($host);
        } elseif ($mode === self::CLOSE_NOTIFICATION) {
            $results['cg'] = $this->manageCloseInheritance($host, 'contact_groups');
            $results['contact'] = $this->manageCloseInheritance($host, 'contacts');
        } else {
            $results['cg'] = $this->manageVerticalInheritance($host, 'contact_groups', 'cg_additive_inheritance');
            $results['contact'] = $this->manageVerticalInheritance($host, 'contacts', 'contact_additive_inheritance');
        }

        if ($generate) {
            $this->setContacts($host, $results['contact']);
            $this->setContactGroups($host, $results['cg']);
        }

        return $results;
    }
}
