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

use App\Kernel;
use Centreon\Infrastructure\RemoteChannel\RpcListenAddress;
use Core\Common\Application\UseCase\VaultTrait;
use Core\MonitoringServer\Application\Repository\ReadMonitoringServerRepositoryInterface;
use Pimple\Container;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Class
 *
 * @class Broker
 */
class Broker extends AbstractObjectJSON
{
    use VaultTrait;
    private const STREAM_BBDO_SERVER = 'bbdo_server';
    private const STREAM_BBDO_CLIENT = 'bbdo_client';
    private const EVENT_SCRIPT_LOGGER_MINIMUM_VERSION = '25.10.3';

    /** @var array|null */
    protected $engine = null;

    /** @var mixed|null */
    protected $broker = null;

    /** @var string|null */
    protected $generate_filename = null;

    /** @var string|null */
    protected $object_name = null;

    /** @var string */
    protected $attributes_select = '
        config_id,
        config_name,
        config_filename,
        config_write_timestamp,
        config_write_thread_id,
        ns_nagios_server,
        event_queue_max_size,
        event_queues_total_size,
        command_file,
        cache_directory,
        stats_activate,
        daemon,
        log_directory,
        log_filename,
        log_max_size,
        pool_size,
        bbdo_version
    ';

    /** @var string */
    protected $attributes_select_parameters = '
        config_group,
        config_group_id,
        config_id,
        config_key,
        config_value,
        grp_level,
        subgrp_id,
        parent_grp_id,
        fieldIndex
    ';

    /** @var string */
    protected $attributes_engine_parameters = '
        id,
        uid,
        name,
        centreonbroker_module_path,
        centreonbroker_cfg_path,
        centreonbroker_logs_path,
        poller_type,
        remote_channel
    ';

    /** @var string[] */
    protected $exclude_parameters = ['blockId'];

    /** @var string[] */
    protected $authorized_empty_field = ['db_password'];

    /** @var CentreonDBStatement|null */
    protected $stmt_engine = null;

    /** @var CentreonDBStatement|null */
    protected $stmt_broker = null;

    /** @var CentreonDBStatement|null */
    protected $stmt_broker_parameters = null;

    /** @var CentreonDBStatement|null */
    protected $stmt_engine_parameters = null;

    /** @var CentreonDBStatement|null */
    protected $stmt_poller_version = null;

    /** @var array<int, string|null> */
    protected $cachePollerVersion = [];

    /** @var array|null */
    protected $cacheExternalValue = null;

    /** @var array|null */
    protected $cacheLogValue = null;

    /** @var object|null */
    protected $readVaultConfigurationRepository = null;

    private ReadMonitoringServerRepositoryInterface $readMonitoringServerRepository;

    /**
     * Broker constructor
     *
     * @param Container $dependencyInjector
     *
     * @throws LogicException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function __construct(Container $dependencyInjector)
    {
        parent::__construct($dependencyInjector);

        // Get Centeron Vault Storage configuration
        $kernel = Kernel::createForWeb();
        $this->readVaultConfigurationRepository = $kernel->getContainer()->get(
            Core\Security\Vault\Application\Repository\ReadVaultConfigurationRepositoryInterface::class
        );
        $this->readMonitoringServerRepository = $kernel->getContainer()->get(
            ReadMonitoringServerRepositoryInterface::class
        );
    }

    /**
     * @param $poller
     *
     * @throws PDOException
     * @throws RuntimeException
     * @return void
     */
    public function generateFromPoller($poller): void
    {
        $this->generate($poller['id'], $poller['localhost']);
    }

    /**
     * @throws PDOException
     * @return void
     */
    private function getExternalValues(): void
    {
        if (! is_null($this->cacheExternalValue)) {
            return;
        }

        $this->cacheExternalValue = [];
        $stmt = $this->backend_instance->db->prepare("
            SELECT CONCAT(cf.fieldname, '_', cttr.cb_tag_id, '_', ctfr.cb_type_id) as name, external
            FROM cb_field cf, cb_type_field_relation ctfr, cb_tag_type_relation cttr
            WHERE cf.external IS NOT NULL
            AND cf.cb_field_id = ctfr.cb_field_id
            AND ctfr.cb_type_id = cttr.cb_type_id
        ");
        $stmt->execute();
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $this->cacheExternalValue[$row['name']] = $row['external'];
        }
    }

    /**
     * @throws PDOException
     * @return void
     */
    private function getLogsValues(): void
    {
        if (! is_null($this->cacheLogValue)) {
            return;
        }
        $this->cacheLogValue = [];
        $stmt = $this->backend_instance->db->prepare('
            SELECT relation.`id_centreonbroker`, log.`name`, lvl.`name` as level
            FROM `cfg_centreonbroker_log` relation
            INNER JOIN `cb_log` log
                ON relation.`id_log` = log.`id`
            INNER JOIN `cb_log_level` lvl
                ON relation.`id_level` = lvl.`id`
        ');
        $stmt->execute();
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $this->cacheLogValue[$row['id_centreonbroker']][$row['name']] = $row['level'];
        }
    }

    /**
     * @param int $pollerId
     * @param int|null $pollerUid
     *
     * @throws PDOException
     * @return string|null
     */
    private function getPollerVersion(int $pollerId, ?int $pollerUid): ?string
    {
        if (! array_key_exists($pollerId, $this->cachePollerVersion)) {
            if (is_null($this->stmt_poller_version)) {
                $this->stmt_poller_version = $this->backend_instance->db_cs->prepare(
                    "SELECT `version` FROM instances
                    WHERE instance_id IN (:poller_id, :poller_uid)
                    AND `version` IS NOT NULL AND `version` <> ''
                    ORDER BY last_alive DESC LIMIT 1"
                );
            }
            $this->stmt_poller_version->bindValue(':poller_id', $pollerId, PDO::PARAM_INT);
            $this->stmt_poller_version->bindValue(':poller_uid', $pollerUid ?? $pollerId, PDO::PARAM_INT);
            $this->stmt_poller_version->execute();
            $version = $this->stmt_poller_version->fetchColumn();
            $this->cachePollerVersion[$pollerId] = is_string($version) && $version !== '' ? $version : null;
        }

        return $this->cachePollerVersion[$pollerId];
    }

    /**
     * @param $poller_id
     * @param $localhost
     * @param mixed $pollerId
     *
     * @throws PDOException
     * @throws RuntimeException
     * @return void
     */
    private function generate($pollerId, $localhost): void
    {
        $this->getExternalValues();

        if (is_null($this->stmt_broker)) {
            $this->stmt_broker = $this->backend_instance->db->prepare("
            SELECT {$this->attributes_select}
            FROM cfg_centreonbroker
            WHERE ns_nagios_server = :poller_id
            AND config_activate = '1'
            ");
        }
        $this->stmt_broker->bindParam(':poller_id', $pollerId, PDO::PARAM_INT);
        $this->stmt_broker->execute();

        $this->getEngineParameters($pollerId);

        if (is_null($this->stmt_broker_parameters)) {
            $this->stmt_broker_parameters = $this->backend_instance->db->prepare("SELECT
              {$this->attributes_select_parameters}
            FROM cfg_centreonbroker_info
            WHERE config_id = :config_id
            ORDER BY config_group, config_group_id
            ");
        }

        $watchdog = [];
        $anomalyDetectionLuaOutputGroupID = -1;

        $result = $this->stmt_broker->fetchAll(PDO::FETCH_ASSOC);
        foreach ($result as $row) {
            $this->generate_filename = $row['config_filename'];
            $object = [];

            $config_name = $row['config_name'];
            $cache_directory = $row['cache_directory'];
            $stats_activate = $row['stats_activate'];

            // Base parameters
            $object['broker_id'] = (int) $row['config_id'];
            $object['broker_name'] = $row['config_name'];
            $object['poller_id'] = (int) $this->engine['id'];
            if ($this->engine['uid'] !== null) {
                $object['uid'] = (int) $this->engine['uid'];
            }
            $object['poller_name'] = $this->engine['name'];
            $object['module_directory'] = (string) $this->engine['broker_modules_path'];
            $object['log_timestamp'] = filter_var($row['config_write_timestamp'], FILTER_VALIDATE_BOOLEAN);
            $object['log_thread_id'] = filter_var($row['config_write_thread_id'], FILTER_VALIDATE_BOOLEAN);
            $object['event_queue_max_size'] = (int) $row['event_queue_max_size'];
            if (! empty($row['event_queues_total_size'])) {
                $object['event_queues_total_size'] = (int) $row['event_queues_total_size'];
            }
            $object['command_file'] = (string) $row['command_file'];
            $object['cache_directory'] = (string) $cache_directory;
            $object['bbdo_version'] = (string) $row['bbdo_version'];
            if (! empty($row['pool_size'])) {
                $object['pool_size'] = (int) $row['pool_size'];
            }

            if ($row['daemon'] == '1') {
                $watchdog['cbd'][] = [
                    'name' => $row['config_name'],
                    'configuration_file' => $this->engine['broker_cfg_path'] . '/' . $row['config_filename'],
                    'run' => true,
                    'reload' => true,
                ];
            }

            $this->stmt_broker_parameters->bindParam(':config_id', $row['config_id'], PDO::PARAM_INT);
            $this->stmt_broker_parameters->execute();
            $resultParameters = $this->stmt_broker_parameters->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

            // logger
            $object['log']['directory'] = HtmlAnalyzer::sanitizeAndRemoveTags($row['log_directory']);
            $object['log']['filename'] = HtmlAnalyzer::sanitizeAndRemoveTags($row['log_filename']);
            $object['log']['max_size'] = filter_var($row['log_max_size'], FILTER_VALIDATE_INT);
            $this->getLogsValues();
            $logs = $this->cacheLogValue[$object['broker_id']];

            // brokers < 25.10.3 reject unknown loggers
            if (isset($logs['event_script'])) {
                $pollerVersion = $this->getPollerVersion(
                    (int) $pollerId,
                    $this->engine['uid'] !== null ? (int) $this->engine['uid'] : null
                );
                if (
                    $pollerVersion === null
                    || version_compare($pollerVersion, self::EVENT_SCRIPT_LOGGER_MINIMUM_VERSION, '<')
                ) {
                    unset($logs['event_script']);
                }
            }

            $object['log']['loggers'] = $logs;

            $reindexedObjectKeys = [];

            // Flow parameters
            foreach ($resultParameters as $key => $value) {
                // We search the BlockId
                $blockId = 0;
                for ($i = count($value); $i > 0; $i--) {
                    if (isset($value[$i]['config_key']) && $value[$i]['config_key'] == 'blockId') {
                        $blockId = $value[$i]['config_value'];
                        $configGroupId = $value[$i]['config_group_id'];
                        break;
                    }
                }

                $subValuesToCastInArray = [];
                $rrdCacheOption = null;
                $rrdCached = null;
                foreach ($value as $subvalue) {
                    if (
                        ! isset($subvalue['fieldIndex'])
                        || $subvalue['fieldIndex'] == ''
                        || is_null($subvalue['fieldIndex'])
                    ) {
                        if (in_array($subvalue['config_key'], $this->exclude_parameters)) {
                            continue;
                        }
                        if (trim($subvalue['config_value']) == ''
                            && ! in_array(
                                $subvalue['config_key'],
                                $this->authorized_empty_field
                            )
                        ) {
                            continue;
                        }
                        if (in_array($subvalue['config_key'], ['category', 'event'])) {
                            $object[$key][$subvalue['config_group_id']]['filters'][$subvalue['config_key']][]
                                = $subvalue['config_value'];
                        } elseif (in_array($subvalue['config_key'], ['rrd_cached_option', 'rrd_cached'])) {
                            if ($subvalue['config_key'] === 'rrd_cached_option') {
                                $rrdCacheOption = $subvalue['config_value'];
                            } elseif ($subvalue['config_key'] === 'rrd_cached') {
                                $rrdCached = $subvalue['config_value'];
                            }
                            if ($rrdCached && $rrdCacheOption) {
                                if ($rrdCacheOption === 'tcp') {
                                    $object[$key][$subvalue['config_group_id']]['port'] = $rrdCached;
                                } elseif ($rrdCacheOption === 'unix') {
                                    $object[$key][$subvalue['config_group_id']]['path'] = $rrdCached;
                                }
                            }
                        } else {
                            $object[$key][$subvalue['config_group_id']][$subvalue['config_key']]
                                = $subvalue['config_value'];

                            // We override with external values
                            if (isset($this->cacheExternalValue[$subvalue['config_key'] . '_' . $blockId])) {
                                $object[$key][$subvalue['config_group_id']][$subvalue['config_key']]
                                    = $this->getInfoDb(
                                        $this->cacheExternalValue[$subvalue['config_key'] . '_' . $blockId]
                                    );
                            }
                            // Let broker insert in index data in pollers
                            if (
                                $subvalue['config_key'] === 'type'
                                && $subvalue['config_value'] === 'storage'
                                && ! $localhost
                            ) {
                                $object[$key][$subvalue['config_group_id']]['insert_in_index_data'] = 'yes';
                            }
                        }
                    } else {
                        $res = explode('__', $subvalue['config_key'], 3);
                        $object[$key][$subvalue['config_group_id']][$res[0]][(int) $subvalue['fieldIndex']][$res[1]]
                            = $subvalue['config_value'];
                        $subValuesToCastInArray[$subvalue['config_group_id']][] = $res[0];

                        if ((strcmp(
                            $object[$key][$subvalue['config_group_id']]['name'],
                            'forward-to-anomaly-detection'
                        ) == 0)
                            && (strcmp(
                                $object[$key][$subvalue['config_group_id']]['path'],
                                '/usr/share/centreon-broker/lua/centreon-anomaly-detection.lua'
                            ) == 0)
                        ) {
                            $anomalyDetectionLuaOutputGroupID = $subvalue['config_group_id'];
                        }
                    }
                }

                // Check if we need to add values from external
                foreach ($this->cacheExternalValue as $key2 => $value2) {
                    if (preg_match('/^(.+)_' . $blockId . '$/', $key2, $matches)) {
                        if (! isset($object[$configGroupId][$key][$matches[1]])) {
                            $object[$key][$configGroupId][$matches[1]]
                                = $this->getInfoDb($value2);
                        }
                    }
                }

                // cast into arrays instead of objects with integer as key
                foreach ($subValuesToCastInArray as $configGroupId => $subValues) {
                    foreach ($subValues as $subValue) {
                        $object[$key][$configGroupId][$subValue]
                            = array_values($object[$key][$configGroupId][$subValue]);
                    }
                }

                $reindexedObjectKeys[] = $key;
            }

            // Stats parameters
            if ($stats_activate == '1') {
                $object['stats'] = [
                    [
                        'type' => 'stats',
                        'name' => $config_name . '-stats',
                        'json_fifo' => $cache_directory . '/' . $config_name . '-stats.json',
                    ],
                ];
            }

            if ($anomalyDetectionLuaOutputGroupID >= 0) {
                $luaParameters = $this->generateAnomalyDetectionLuaParameters();
                if ($luaParameters !== []) {
                    $object['output'][$anomalyDetectionLuaOutputGroupID]['lua_parameter'] = array_merge_recursive(
                        $object['output'][$anomalyDetectionLuaOutputGroupID]['lua_parameter'],
                        $luaParameters
                    );
                }
                $anomalyDetectionLuaOutputGroupID = -1;
            }

            // gRPC management API (no authentication), not the BBDO input the pollers dial
            $object['grpc'] = [
                'rpc_port' => 51000 + (int) $row['config_id'],
                'listen_address' => RpcListenAddress::of($this->engine['poller_type'], $this->engine['remote_channel']),
            ];

            // Force as list-array eventually wrong indexed object keys (input, output)
            foreach ($reindexedObjectKeys as $key) {
                if (is_array($object[$key])) {
                    $object[$key] = array_values($object[$key]);
                }
            }

            // Remove unnecessary element form inputs and output for stream types bbdo
            $object = $this->cleanBbdoStreams($object);

            // Add vault path if vault if defined
            if ($this->readVaultConfigurationRepository->exists()) {
                $object['vault_configuration'] = $this->readVaultConfigurationRepository->getLocation();
            }

            if ($this->isVaultEnabled && $this->readVaultRepository !== null) {
                foreach ($object['output'] as $outputIndex => $output) {
                    $this->processVaultOutput($output, $outputIndex, $object);
                }
            }
            $shouldBeEncrypted = $this->readMonitoringServerRepository->isEncryptionReady($pollerId);
            $dbSslEnabled = null;
            if (isset($_ENV['DATABASE_SSL_ENABLED'])) {
                $dbSslEnabled = filter_var($_ENV['DATABASE_SSL_ENABLED'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($dbSslEnabled === null) {
                    throw new InvalidArgumentException(
                        sprintf('Invalid value "%s" for DATABASE_SSL_ENABLED: expected a boolean value.', $_ENV['DATABASE_SSL_ENABLED'])
                    );
                }
            }
            $dbSslVerifyCert = null;
            if (isset($_ENV['DATABASE_VERIFY_SERVER_CERT'])) {
                $dbSslVerifyCert = filter_var($_ENV['DATABASE_VERIFY_SERVER_CERT'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($dbSslVerifyCert === null) {
                    throw new InvalidArgumentException(
                        sprintf('Invalid value "%s" for DATABASE_VERIFY_SERVER_CERT: expected a boolean value.', $_ENV['DATABASE_VERIFY_SERVER_CERT'])
                    );
                }
            }
            $dbSslCa = $_ENV['DATABASE_CA_PATH'] ?? null;
            foreach ($object['output'] as &$output) {
                if (in_array($output['type'], ['sql', 'storage', 'unified_sql'])) {
                    // Strings: Broker keeps only string values of an output's
                    // parameters, a JSON boolean is dropped (TLS silently off).
                    if ($dbSslEnabled !== null) {
                        $output['db_ssl_enabled'] = $dbSslEnabled ? 'yes' : 'no';
                    }
                    if ($dbSslVerifyCert !== null) {
                        $output['db_ssl_verify_cert'] = $dbSslVerifyCert ? 'yes' : 'no';
                    }
                    if ($dbSslCa !== null) {
                        $output['db_ssl_ca'] = $dbSslCa;
                    }
                    if (array_key_exists('db_password', $output)) {
                        $output['db_password'] = $shouldBeEncrypted
                            ? 'encrypt::' . $this->engineContextEncryption->crypt($output['db_password'])
                            : $output['db_password'];
                    }
                }
                if (! isset($output['lua_parameter']) || ! is_array($output['lua_parameter'])) {
                    continue;
                }

                foreach ($output['lua_parameter'] as &$luaParameter) {
                    if (
                        isset($luaParameter['type'], $luaParameter['value'])
                        && $luaParameter['type'] === 'password'
                        && is_string($luaParameter['value'])
                    ) {
                        $luaParameter['value'] = $shouldBeEncrypted
                        ? 'encrypt::' . $this->engineContextEncryption->crypt($luaParameter['value'])
                        : $luaParameter['value'];
                    }
                }
            }
            $object = $this->addRemoteChannelParameters($object, $row['daemon'] == '1', $shouldBeEncrypted);

            // Generate file
            $this->generateFile($object);
            $this->writeFile($this->backend_instance->getPath());
        }

        // Manage path of cbd watchdog log
        $watchdogLogsPath = $this->engine['broker_logs_path'] === null || empty(trim($this->engine['broker_logs_path']))
            ? '/var/log/centreon-broker/watchdog.log'
            : trim($this->engine['broker_logs_path']) . '/watchdog.log';
        $watchdog['log'] = $watchdogLogsPath;

        $this->generate_filename = 'watchdog.json';
        $this->generateFile($watchdog);
        $this->writeFile($this->backend_instance->getPath());
    }

    /**
     * MON-215450 (gorgone-less PoC, contracts.md § 1 and § 2):
     * - central broker daemon (the cbd with a unified_sql output): its remote API listener, generated whenever
     *   CENTREON_BROKER_API_TOKEN is set (the web reaches every broker-channel poller through it);
     * - engine module (cbmod) of a poller on the broker channel (nagios_server.remote_channel = 'broker'):
     *   accept downstream remote actions; remote_actions_insecure (no TLS) only with
     *   CENTREON_BROKER_REMOTE_ACTIONS_INSECURE, PoC escape hatch.
     *
     * @param array<string,mixed> $object
     *
     * @return array<string,mixed>
     */
    private function addRemoteChannelParameters(array $object, bool $isDaemon, bool $shouldBeEncrypted): array
    {
        $isTls = filter_var(getenv('CENTREON_BROKER_TLS'), FILTER_VALIDATE_BOOLEAN);

        if ($isDaemon) {
            $hasUnifiedSql = false;
            foreach ($object['output'] ?? [] as $output) {
                if (($output['type'] ?? null) === 'unified_sql') {
                    $hasUnifiedSql = true;
                    break;
                }
            }
            if (! $hasUnifiedSql) {
                return $object;
            }
            if ($isTls) {
                $object = $this->addCentralInputTls($object);
            }
            $token = trim((string) getenv('CENTREON_BROKER_API_TOKEN'));
            if ($token === '') {
                return $object;
            }
            $port = parse_url((string) getenv('CENTREON_BROKER_API_URL'), PHP_URL_PORT);
            $object['remote_api'] = [
                'listen_address' => trim((string) getenv('CENTREON_BROKER_API_LISTEN_ADDRESS')) ?: '0.0.0.0',
                'port' => (string) (is_int($port) ? $port : 8099),
                'token' => $shouldBeEncrypted ? 'encrypt::' . $this->engineContextEncryption->crypt($token) : $token,
            ];

            return $object;
        }

        // Every engine module attached to the TLS central input must be TLS, whatever its channel (a poller still on
        // the gorgone channel, e.g. the central poller at bootstrap, would otherwise never connect).
        if ($isTls) {
            $object = $this->addPollerOutputTls($object);
        }
        if (($this->engine['remote_channel'] ?? 'gorgone') === 'broker') {
            $object['remote_actions'] = 'yes';
            if (filter_var(getenv('CENTREON_BROKER_REMOTE_ACTIONS_INSECURE'), FILTER_VALIDATE_BOOLEAN)) {
                $object['remote_actions_insecure'] = 'yes';
            }
        }

        return $object;
    }

    /**
     * MON-215450 (contracts.md § 6.1): the central broker daemon listens on gRPC with TLS (central identity).
     * A listening ipv4 (TCP) input becomes a bbdo_server: TCP TLS needs a client certificate per poller, gRPC only the
     * CA on the poller side.
     *
     * @param array<string,mixed> $object
     *
     * @return array<string,mixed>
     */
    private function addCentralInputTls(array $object): array
    {
        $certificate = self::getEnvOrDefault('CENTREON_BROKER_TLS_CERT_PATH', '/etc/centreon-broker/certs/central.crt');
        $privateKey = self::getEnvOrDefault('CENTREON_BROKER_TLS_KEY_PATH', '/etc/centreon-broker/certs/central.key');
        foreach ($object['input'] ?? [] as $index => $input) {
            $type = $input['type'] ?? null;
            $host = trim((string) ($input['host'] ?? ''));
            if ($type === 'ipv4' && $host === '') {
                $input = self::withoutTcpKeys($input);
                $input['type'] = self::STREAM_BBDO_SERVER;
                $input['host'] = '0.0.0.0';
            } elseif ($type !== self::STREAM_BBDO_SERVER) {
                continue;
            }
            $input['transport_protocol'] = 'grpc';
            $input['encryption'] = 'yes';
            $input['certificate'] = $certificate;
            $input['private_key'] = $privateKey;
            $object['input'][$index] = $input;
        }

        return $object;
    }

    /**
     * MON-215450 (contracts.md § 6.1): the engine module verifies the central identity (gRPC, TLS, CA + name).
     * An ipv4 (TCP) output with a host becomes a bbdo_client.
     *
     * @param array<string,mixed> $object
     *
     * @return array<string,mixed>
     */
    private function addPollerOutputTls(array $object): array
    {
        $caCertificate = self::getEnvOrDefault('CENTREON_BROKER_TLS_CA_PATH', '/etc/centreon-broker/certs/ca.crt');
        $hostname = trim((string) getenv('CENTREON_BROKER_TLS_HOSTNAME'));
        foreach ($object['output'] ?? [] as $index => $output) {
            $type = $output['type'] ?? null;
            $host = trim((string) ($output['host'] ?? ''));
            if ($type === 'ipv4' && $host !== '') {
                $output = self::withoutTcpKeys($output);
                $output['type'] = self::STREAM_BBDO_CLIENT;
            } elseif ($type !== self::STREAM_BBDO_CLIENT) {
                continue;
            }
            $output['transport_protocol'] = 'grpc';
            $output['encryption'] = 'yes';
            $output['ca_certificate'] = $caCertificate;
            // MON-215450 phase 2g (contracts.md § 11.W3): the TLS name is what the poller dials, so that a poller
            // dialing the central's public name checks that name. CENTREON_BROKER_TLS_HOSTNAME only names an IP
            // literal (no SAN check by name possible on an IP the certificate does not carry).
            $isNamedHost = $host !== '' && filter_var($host, FILTER_VALIDATE_IP) === false;
            $output['ca_name'] = $isNamedHost || $hostname === '' ? $host : $hostname;
            $object['output'][$index] = $output;
        }

        return $object;
    }

    /**
     * Keys of the TCP (ipv4) stream that a bbdo_client/bbdo_server does not take.
     *
     * @param array<string,mixed> $stream
     *
     * @return array<string,mixed>
     */
    private static function withoutTcpKeys(array $stream): array
    {
        foreach (
            ['protocol', 'tls', 'public_cert', 'tls_hostname', 'negotiation', 'compression', 'compression_level',
                'compression_buffer', 'one_peer_retention_mode', 'retention'] as $key
        ) {
            unset($stream[$key]);
        }

        return $stream;
    }

    private static function getEnvOrDefault(string $name, string $default): string
    {
        $value = trim((string) getenv($name));

        return $value !== '' ? $value : $default;
    }

    /**
     * Remove unnecessary element form inputs and output for stream types bbdo
     *
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function cleanBbdoStreams(array $config): array
    {
        if (isset($config['input'])) {
            foreach ($config['input'] as $key => $inputCfg) {
                if ($inputCfg['type'] === self::STREAM_BBDO_SERVER) {
                    unset($config['input'][$key]['compression'], $config['input'][$key]['retention']);

                    if ($config['input'][$key]['encryption'] === 'no') {
                        unset($config['input'][$key]['private_key'], $config['input'][$key]['certificate']);

                    }
                }
                if ($inputCfg['type'] === self::STREAM_BBDO_CLIENT) {
                    unset($config['input'][$key]['compression']);

                    if ($config['input'][$key]['encryption'] === 'no') {
                        unset($config['input'][$key]['ca_certificate'], $config['input'][$key]['ca_name']);

                    }
                }
            }
        }
        if (isset($config['output'])) {
            foreach ($config['output'] as $key => $inputCfg) {
                if ($inputCfg['type'] === self::STREAM_BBDO_SERVER && $config['output'][$key]['encrypt'] === 'no') {
                    unset($config['output'][$key]['private_key'], $config['output'][$key]['certificate']);

                }
                if ($inputCfg['type'] === self::STREAM_BBDO_CLIENT && $config['output'][$key]['encrypt'] === 'no') {
                    unset($config['output'][$key]['ca_certificate'], $config['output'][$key]['ca_name']);

                }
            }
        }

        return $config;
    }

    /**
     * @param $poller_id
     *
     * @throws PDOException
     * @return void
     */
    private function getEngineParameters($poller_id): void
    {
        if (is_null($this->stmt_engine_parameters)) {
            $this->stmt_engine_parameters = $this->backend_instance->db->prepare("SELECT
              {$this->attributes_engine_parameters}
            FROM nagios_server
            WHERE id = :poller_id
            ");
        }
        $this->stmt_engine_parameters->bindParam(':poller_id', $poller_id, PDO::PARAM_INT);
        $this->stmt_engine_parameters->execute();
        try {
            $row = $this->stmt_engine_parameters->fetch(PDO::FETCH_ASSOC);
            $this->engine['id'] = $row['id'];
            $this->engine['uid'] = $row['uid'];
            $this->engine['name'] = $row['name'];
            $this->engine['broker_modules_path'] = $row['centreonbroker_module_path'];
            $this->engine['broker_cfg_path'] = $row['centreonbroker_cfg_path'];
            $this->engine['broker_logs_path'] = $row['centreonbroker_logs_path'];
            $this->engine['poller_type'] = $row['poller_type'] ?: 'vm';
            $this->engine['remote_channel'] = $row['remote_channel'] ?? 'gorgone';
        } catch (Exception $e) {
            throw new Exception('Exception received : ' . $e->getMessage() . "\n");
        }
    }

    /**
     * @param $string
     *
     * @throws PDOException
     * @return array|false|mixed|string
     */
    private function getInfoDb($string)
    {
        // Default values
        $s_db = 'centreon';
        $s_rpn = null;
        // Parse string
        $configs = explode(':', $string);
        foreach ($configs as $config) {
            if (! str_contains($config, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $config);
            switch ($key) {
                case 'D':
                    $s_db = (string) $value;
                    break;
                case 'T':
                    $s_table = (string) $value;
                    break;
                case 'C':
                    $s_column = (string) $value;
                    break;
                case 'K':
                    $s_key = (string) $value;
                    break;
                case 'CK':
                    $s_column_key = (string) $value;
                    break;
                case 'RPN':
                    $s_rpn = $value;
                    break;
            }
        }
        // Construct query
        if (! isset($s_table) || ! isset($s_column)) {
            return false;
        }
        // Table/column names cannot be bound as parameters: validate them as
        // strict SQL identifiers to prevent injection through the config string.
        $s_table = $this->validateSqlIdentifier($s_table);
        $s_column = $this->validateSqlIdentifier($s_column);

        $hasKeyFilter = isset($s_column_key, $s_key);
        $query = 'SELECT `' . $s_column . '` FROM `' . $s_table . '`';
        if ($hasKeyFilter) {
            $s_column_key = $this->validateSqlIdentifier($s_column_key);
            $query .= ' WHERE `' . $s_column_key . '` = :key';
        }

        // Execute the query
        switch ($s_db) {
            case 'centreon':
                $db = $this->backend_instance->db;
                break;
            case 'centreon_storage':
                $db = $this->backend_instance->db_cs;
                break;
            default:
                throw new InvalidArgumentException(
                    sprintf('Unknown database "%s"', $s_db)
                );
        }

        $stmt = $db->prepare($query);
        if ($hasKeyFilter) {
            $stmt->bindValue(':key', $s_key, PDO::PARAM_STR);
        }
        $stmt->execute();

        $infos = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $val = $row[$s_column];
            if (! is_null($s_rpn)) {
                $val = (string) $this->rpnCalc($s_rpn, $val);
            }
            $infos[] = $val;
        }
        if (count($infos) == 0) {
            return '';
        }
        if (count($infos) == 1) {
            return $infos[0];
        }

        return $infos;
    }

    /**
     * Validate a string used as a SQL identifier (table or column name).
     *
     * Identifiers cannot be passed as bound parameters, so they must be
     * restricted to a safe character set before being concatenated into a query.
     *
     * @param string $identifier
     *
     * @throws InvalidArgumentException
     * @return string
     */
    private function validateSqlIdentifier(string $identifier): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $identifier) !== 1) {
            throw new InvalidArgumentException(
                sprintf('Invalid SQL identifier "%s"', $identifier)
            );
        }

        return $identifier;
    }

    /**
     * @param $rpn
     * @param $val
     *
     * @return float|int|mixed|string
     */
    private function rpnCalc($rpn, $val)
    {
        if (! is_numeric($val)) {
            return $val;
        }
        try {
            $val = array_reduce(
                preg_split('/\s+/', $val . ' ' . $rpn),
                [$this, 'rpnOperation']
            );

            return $val[0];
        } catch (InvalidArgumentException $e) {
            return $val;
        }
    }

    /**
     * @param $result
     * @param $item
     *
     * @throws InvalidArgumentException
     * @return array|mixed
     */
    private function rpnOperation($result, $item)
    {
        if (in_array($item, ['+', '-', '*', '/'])) {
            if (count($result) < 2) {
                throw new InvalidArgumentException('Not enough arguments to apply operator');
            }
            $a = $result[0];
            $b = $result[1];
            $result = [];
            $result[0] = eval("return {$a} {$item} {$b};");
        } elseif (is_numeric($item)) {
            $result[] = $item;
        } else {
            throw new InvalidArgumentException('Unrecognized symbol ' . $item);
        }

        return $result;
    }

    /**
     * Method retrieving the Centreon Platform UUID generated during web installation
     *
     * @return string|null
     */
    private function getCentreonPlatformUuid(): ?string
    {
        $db = $this->backend_instance->db;
        $result = $db->query("SELECT `value` FROM informations WHERE `key` = 'uuid'");

        if (! $record = $result->fetch(PDO::FETCH_ASSOC)) {
            return null;
        }

        return $record['value'];
    }

    /**
     * Generate complete proxy url.
     *
     * @throws PDOException
     *
     * @return array with lua parameters
     */
    private function generateAnomalyDetectionLuaParameters(): array
    {
        $pearDB = $this->backend_instance->db;

        $sql = <<<'SQL'
            SELECT
              `key`,
              `value`
            FROM
              `options`
            WHERE
              `key` IN (
                'saas_token', 'saas_use_proxy', 'saas_url',
                'proxy_url', 'proxy_port', 'proxy_user', 'proxy_password'
              )
            SQL;

        /**
         * @var array{
         *     saas_token?: null|string,
         *     saas_use_proxy?: null|string,
         *     saas_url?: null|string,
         *     proxy_url?: null|string,
         *     proxy_port?: null|string,
         *     proxy_user?: null|string,
         *     proxy_password?: null|string
         * } $options
         */
        $options = $pearDB->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $luaParameters = [];

        if (array_key_exists('saas_token', $options)) {
            $luaParameters[] = [
                'type' => 'string',
                'name' => 'token',
                'value' => $options['saas_token'],
            ];
        }
        if (array_key_exists('saas_url', $options)) {
            $luaParameters[] = [
                'type' => 'string',
                'name' => 'destination',
                'value' => $options['saas_url'],
            ];
        }
        if (
            ($options['saas_use_proxy'] ?? null) === '1'
            && ($proxyUrl = $options['proxy_url'] ?? null)
        ) {
            $proxyScheme = parse_url($proxyUrl, PHP_URL_SCHEME);

            $proxy = ($proxyScheme ?: 'http') . '://';
            if (! empty($options['proxy_user']) && ! empty($options['proxy_password'])) {
                $proxy .= $options['proxy_user'] . ':' . $options['proxy_password'] . '@';
            }
            if ($proxyScheme) {
                $proxy .= parse_url($proxyUrl, PHP_URL_HOST);
            } else {
                $proxy .= parse_url($proxyUrl, PHP_URL_PATH);
            }
            if (! empty($options['proxy_port'])) {
                $proxy .= ':' . $options['proxy_port'];
            }
            $luaParameters[] = [
                'type' => 'string',
                'name' => 'proxy',
                'value' => $proxy,
            ];
        }

        $luaParameters[] = [
            'type' => 'string',
            'name' => 'centreon_platform_uuid',
            'value' => $this->getCentreonPlatformUuid(),
        ];

        return $luaParameters;
    }

    /**
     * Process vault output and update object with vault data.
     *
     * @param array $output
     * @param int $outputIndex
     * @param array $object
     * @return void
     */
    private function processVaultOutput(array &$output, int $outputIndex, array &$object): void
    {
        foreach ($output as $outputKey => $outputValue) {
            if (is_string($outputValue) && $this->isAVaultPath($outputValue)) {
                $this->updateVaultData($output, $outputKey, $outputValue, $object['output'][$outputIndex]);
            }

            if ($outputKey === 'lua_parameter' && is_array($outputValue)) {
                $this->processLuaParameters($output, $outputKey, $outputValue, $object['output'][$outputIndex]);
            }
        }
    }

    /**
     * Update vault data for a given key.
     *
     * @param array $output
     * @param string $outputKey
     * @param string $outputValue
     * @param array $outputReference
     * @return void
     */
    private function updateVaultData(
        array &$output,
        string $outputKey,
        string $outputValue,
        array &$outputReference,
    ): void {
        $vaultData = $this->readVaultRepository->findFromPath($outputValue);
        $vaultKey = $output['name'] . '_' . $outputKey;
        if (array_key_exists($vaultKey, $vaultData)) {
            $outputReference[$outputKey] = $vaultData[$vaultKey];
        }
    }

    /**
     * Process Lua parameters and update with vault data if applicable.
     *
     * @param array $output
     * @param string $outputKey
     * @param array $luaParameters
     * @param array $outputReference
     * @return void
     */
    private function processLuaParameters(
        array &$output,
        string $outputKey,
        array $luaParameters,
        array &$outputReference,
    ): void {
        foreach ($luaParameters as $parameterIndex => $luaParameter) {
            if ($luaParameter['type'] === 'password'
                && is_string($luaParameter['value'])
                && $this->isAVaultPath($luaParameter['value'])
            ) {
                $vaultData = $this->readVaultRepository->findFromPath($luaParameter['value']);
                $vaultKey = $output['name'] . '_' . $outputKey . '_' . $luaParameter['name'];
                if (array_key_exists($vaultKey, $vaultData)) {
                    $outputReference[$outputKey][$parameterIndex]['value'] = $vaultData[$vaultKey];
                }
            }
        }
    }
}
