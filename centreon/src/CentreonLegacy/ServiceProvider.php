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

namespace CentreonLegacy;

use Centreon\Infrastructure\Provider\AutoloadServiceProviderInterface;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use CentreonLegacy\Core\Migration\MigrationLauncher;
use CentreonLegacy\Core\Module;
use CentreonLegacy\Core\Module\License;
use CentreonLegacy\Core\Utils;
use CentreonLegacy\Core\Widget;
use Pimple\Container;
use Pimple\Psr11\ServiceLocator;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Lock\Store\SemaphoreStore;

class ServiceProvider implements AutoloadServiceProviderInterface
{
    public const CONFIGURATION = 'configuration';
    public const CENTREON_REST_HTTP = 'centreon.rest.http';
    public const CENTREON_LEGACY_UTILS = 'centreon.legacy.utils';
    public const CENTREON_LEGACY_MODULE_HEALTHCHECK = 'centreon.legacy.module.healthcheck';
    public const CENTREON_LEGACY_MODULE_INFORMATION = 'centreon.legacy.module.information';
    public const CENTREON_LEGACY_MODULE_INSTALLER = 'centreon.legacy.module.installer';
    public const CENTREON_LEGACY_MODULE_UPGRADER = 'centreon.legacy.module.upgrader';
    public const CENTREON_LEGACY_MODULE_REMOVER = 'centreon.legacy.module.remover';
    public const CENTREON_LEGACY_MODULE_LICENSE = 'centreon.legacy.module.license';
    public const CENTREON_LEGACY_LICENSE = 'centreon.legacy.license';
    public const CENTREON_LEGACY_WIDGET_INFORMATION = 'centreon.legacy.widget.information';
    public const CENTREON_LEGACY_WIDGET_INSTALLER = 'centreon.legacy.widget.installer';
    public const CENTREON_LEGACY_WIDGET_UPGRADER = 'centreon.legacy.widget.upgrader';
    public const CENTREON_LEGACY_WIDGET_REMOVER = 'centreon.legacy.widget.remover';
    public const CENTREON_LEGACY_MIGRATION_LAUNCHER = 'centreon.legacy.migration.launcher';
    public const CENTREON_LEGACY_CACHE_CLEARER = 'centreon.legacy.cache.clearer';
    public const CENTREON_LEGACY_PENDING_CACHE_CLEAR = 'centreon.legacy.cache.pending_clear';
    public const CENTREON_LEGACY_LOCK_FACTORY = 'centreon.legacy.lock_factory';
    public const CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS = 'centreon.legacy.module.upgrade_progress';
    public const SYMFONY_FINDER = 'sf.finder';

    /**
     * Register CentreonLegacy services.
     *
     * @param Container $pimple
     */
    public function register(Container $pimple): void
    {
        $pimple[static::CENTREON_LEGACY_UTILS] = function (Container $container): Utils\Utils {
            $services = [
                'realtime_db',
                'configuration_db',
                'configuration',
            ];

            $locator = new ServiceLocator($container, $services);

            return new Utils\Utils($locator);
        };

        $pimple[static::SYMFONY_FINDER] = function (Container $container): Finder {
            return new Finder();
        };

        $pimple[static::CENTREON_LEGACY_MIGRATION_LAUNCHER] = function (Container $container): MigrationLauncher {
            return new MigrationLauncher();
        };

        $pimple[static::CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS] = function (Container $container): Module\ModuleUpgradeProgressRepository {
            return new Module\ModuleUpgradeProgressRepository($container['configuration_db']);
        };

        // Shared: a suspension must reach every upgrader of the batch.
        $pimple[static::CENTREON_LEGACY_CACHE_CLEARER] = function (Container $container): CacheClearer {
            return new CacheClearer();
        };

        $pimple[static::CENTREON_LEGACY_PENDING_CACHE_CLEAR] = function (Container $container): PendingCacheClearRepository {
            return new PendingCacheClearRepository($container['configuration_db']);
        };

        // Built as the new kernel builds its default store, so that its locks are the same.
        $pimple[static::CENTREON_LEGACY_LOCK_FACTORY] = function (Container $container): LockFactory {
            $projectDir = \dirname(__DIR__, 2);

            return new LockFactory(SemaphoreStore::isSupported()
                ? new SemaphoreStore($projectDir)
                : new FlockStore(sys_get_temp_dir() . '/symfony-lock/' . hash('xxh64', $projectDir)));
        };

        $this->registerConfiguration($pimple);
        $this->registerRestHttp($pimple);
        $this->registerModule($pimple);
        $this->registerWidget($pimple);
    }

    public static function order(): int
    {
        return 0;
    }

    protected function registerConfiguration(Container $pimple)
    {
        $pimple[static::CONFIGURATION] = function (Container $container): Core\Configuration\Configuration {
            global $conf_centreon, $centreon_path;

            return new Core\Configuration\Configuration(
                $conf_centreon,
                $centreon_path,
                $container[static::SYMFONY_FINDER]
            );
        };
    }

    /**
     * @param Container $pimple
     */
    protected function registerRestHttp(Container $pimple)
    {
        $pimple[static::CENTREON_REST_HTTP] = function (Container $container) {
            return function ($contentType = 'application/json', $logFile = null) {
                // @codeCoverageIgnoreStart
                return new \CentreonRestHttp($contentType, $logFile); // @codeCoverageIgnoreEnd
            };
        };
    }

    protected function registerModule(Container $pimple)
    {
        $pimple[static::CENTREON_LEGACY_MODULE_HEALTHCHECK] = function (Container $container): Module\Healthcheck {
            $services = [
                'configuration',
            ];

            $locator = new ServiceLocator($container, $services);

            return new Module\Healthcheck($locator);
        };

        $pimple[static::CENTREON_LEGACY_MODULE_INFORMATION] = function (Container $container): Module\Information {
            $services = [
                'finder',
                'filesystem',
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_MODULE_LICENSE,
            ];

            $locator = new ServiceLocator($container, $services);

            return new Module\Information($locator);
        };

        $pimple[static::CENTREON_LEGACY_MODULE_INSTALLER] = $pimple->factory(function (Container $container) {
            $services = [
                'filesystem',
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_MODULE_INFORMATION,
                ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER,
                ServiceProvider::CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($moduleName) use ($locator): Module\Installer {
                return new Module\Installer($locator, null, $moduleName);
            };

            return $service;
        });

        $pimple[static::CENTREON_LEGACY_MODULE_UPGRADER] = $pimple->factory(function (Container $container) {
            $services = [
                'finder',
                'filesystem',
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_MODULE_INFORMATION,
                ServiceProvider::CENTREON_LEGACY_MIGRATION_LAUNCHER,
                ServiceProvider::CENTREON_LEGACY_CACHE_CLEARER,
                ServiceProvider::CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($moduleName, $moduleId) use ($locator): Module\Upgrader {
                return new Module\Upgrader($locator, null, $moduleName, null, $moduleId);
            };

            return $service;
        });

        $pimple[static::CENTREON_LEGACY_MODULE_REMOVER] = $pimple->factory(function (Container $container) {
            $services = [
                'filesystem',
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_MODULE_INFORMATION,
                ServiceProvider::CENTREON_LEGACY_MODULE_UPGRADE_PROGRESS,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($moduleName, $moduleId) use ($locator): Module\Remover {
                return new Module\Remover($locator, null, $moduleName, null, $moduleId);
            };

            return $service;
        });

        $pimple[static::CENTREON_LEGACY_MODULE_LICENSE] = $pimple->factory(function (Container $container) {
            $services = [
                ServiceProvider::CENTREON_LEGACY_MODULE_HEALTHCHECK,
            ];

            $locator = new ServiceLocator($container, $services);

            return new License($locator);
        });

        // alias to centreon.legacy.module.license service
        $pimple[static::CENTREON_LEGACY_LICENSE] = function (Container $container): License {
            return $container[ServiceProvider::CENTREON_LEGACY_MODULE_LICENSE];
        };
    }

    protected function registerWidget(Container $pimple)
    {
        $pimple[static::CENTREON_LEGACY_WIDGET_INFORMATION] = function (Container $container): Widget\Information {
            $services = [
                'finder',
                'filesystem',
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
            ];

            $locator = new ServiceLocator($container, $services);

            return new Widget\Information($locator);
        };

        $pimple[static::CENTREON_LEGACY_WIDGET_INSTALLER] = $pimple->factory(function (Container $container) {
            $services = [
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_WIDGET_INFORMATION,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($widgetDirectory) use ($locator): Widget\Installer {
                return new Widget\Installer($locator, null, $widgetDirectory, null);
            };

            return $service;
        });

        $pimple[static::CENTREON_LEGACY_WIDGET_UPGRADER] = $pimple->factory(function (Container $container) {
            $services = [
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_WIDGET_INFORMATION,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($widgetDirectory) use ($locator): Widget\Upgrader {
                return new Widget\Upgrader($locator, null, $widgetDirectory, null);
            };

            return $service;
        });

        $pimple[static::CENTREON_LEGACY_WIDGET_REMOVER] = $pimple->factory(function (Container $container) {
            $services = [
                'configuration_db',
                ServiceProvider::CENTREON_LEGACY_UTILS,
                ServiceProvider::CENTREON_LEGACY_WIDGET_INFORMATION,
            ];

            $locator = new ServiceLocator($container, $services);
            $service = function ($widgetDirectory) use ($locator): Widget\Remover {
                return new Widget\Remover($locator, null, $widgetDirectory, null);
            };

            return $service;
        });
    }
}
