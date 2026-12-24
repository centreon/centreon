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

// The bootstrap may print: keep the JSON response clean.
ob_start();

session_start();
require_once __DIR__ . '/../../steps/functions.php';
adoptUpgradeRunId();
session_write_close();

use Adaptation\Log\LoggerUpgrade;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Infrastructure\Entity\Module;
use CentreonModule\Infrastructure\Service\CentreonModuleService;
use CentreonModule\Infrastructure\Service\ModuleChangeGuard;
use CentreonModule\Infrastructure\Source\ModuleSource;
use CentreonModule\ServiceProvider;
use Composer\InstalledVersions;

// One request per module, so that no gateway timeout spans them all, then a single cache clear.

set_time_limit(0);

$dependencyInjector = Centreon\LegacyContainer::getInstance();
/** @var CentreonModuleService $moduleService */
$moduleService = $dependencyInjector[ServiceProvider::CENTREON_MODULE];
/** @var CacheClearer $cacheClearer */
$cacheClearer = $dependencyInjector[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER];
/** @var ModuleChangeGuard $moduleChangeGuard */
$moduleChangeGuard = $dependencyInjector[ServiceProvider::CENTREON_MODULE_CHANGE_GUARD];

$logFailure = static function (string $message, Throwable $exception): void {
    LoggerUpgrade::create()->error(InstalledVersions::getRootPackage()['pretty_version'], $message, $exception);
};
$logOutput = static function (string $context): void {
    $output = trim((string) ob_get_clean());
    if ($output !== '') {
        LoggerUpgrade::create()->warning(
            InstalledVersions::getRootPackage()['pretty_version'],
            sprintf('%s printed: %s', $context, $output)
        );
    }
};
$logOutput('Loading the module services');
$format = static fn (string $message): string => HtmlSanitizer::createFromString((string) preg_replace('/\s+/', ' ', $message))
    ->sanitize()
    ->getString();

switch ($_POST['action'] ?? '') {
    case 'list':
        // Module configuration files may print: keep the JSON response clean.
        ob_start();

        try {
            $modules = array_map(
                static fn (Module $module): string => $module->getId(),
                $moduleService->getOutdated(ModuleSource::TYPE),
            );
            $logOutput('Listing the outdated modules');
            echo json_encode(['result' => 0, 'modules' => $modules], JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $logOutput('Listing the outdated modules');
            $logFailure('Listing the outdated modules failed', $exception);
            // Not blocking: the modules can be upgraded later from the Extension Manager.
            echo json_encode(['result' => 0, 'modules' => [], 'warning' => true, 'msg' => $format($exception->getMessage())], JSON_THROW_ON_ERROR);
        }

        break;
    case 'update':
        $id = (string) ($_POST['id'] ?? '');
        // Legacy upgrade scripts may print: keep the JSON response clean.
        ob_start();

        try {
            // Never a path from the request: a module directory name only.
            $isFound = preg_match('/^[\w-]+$/D', $id) === 1;
            $isUpdated = $isFound && $moduleChangeGuard->withLock(static function () use ($moduleChangeGuard, $cacheClearer, $moduleService, $id, $logFailure, &$isFound): void {
                // Under the lock: the installed modules are read once, then reused by the dependency traversal.
                $isFound = $moduleService->getDetail($id, ModuleSource::TYPE) instanceof Module;
                if (! $isFound) {
                    return;
                }

                $clearsCache = ! $moduleChangeGuard->deferCacheClear($id);
                try {
                    $cacheClearer->suspended(static fn () => $moduleService->updateIfOutdated($id, ModuleSource::TYPE));
                } finally {
                    if ($clearsCache) {
                        try {
                            $moduleChangeGuard->clearCache();
                        } catch (Throwable $exception) {
                            // The final cache step clears it.
                            $logFailure(sprintf('Clearing the cache after the update of the "%s" module failed', $id), $exception);
                        }
                    }
                }
            });
            if (! $isFound) {
                ob_end_clean();
                echo json_encode(['result' => 0, 'warning' => true, 'msg' => 'Module not found'], JSON_THROW_ON_ERROR);

                break;
            }
            if (! $isUpdated) {
                ob_end_clean();
                // Blocking: going on would clear the cache under the running update.
                echo json_encode([
                    'result' => 1,
                    'busy' => true,
                    'msg' => 'An update is still running: wait, then Refresh',
                ], JSON_THROW_ON_ERROR);

                break;
            }
            $logOutput(sprintf('The upgrade of the "%s" module', $id));
            echo json_encode(['result' => 0, 'msg' => 'OK'], JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $logOutput(sprintf('The upgrade of the "%s" module', $id));
            $logFailure(sprintf('The update of the "%s" module failed', $id), $exception);
            echo json_encode([
                'result' => 0,
                'warning' => true,
                'msg' => $format('Failed, retry it from the Extension Manager: ' . $exception->getMessage()),
            ], JSON_THROW_ON_ERROR);
        }

        break;
    case 'clearCache':
        try {
            if (! $moduleChangeGuard->withLock($moduleChangeGuard->clearCache(...))) {
                echo json_encode([
                    'result' => 1,
                    'busy' => true,
                    'msg' => 'An update is still running: wait, then Refresh',
                ], JSON_THROW_ON_ERROR);

                break;
            }
            echo json_encode(['result' => 0, 'msg' => 'OK'], JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $logFailure('Clearing the cache after updating the modules failed', $exception);
            // Blocking: the application needs its cache.
            echo json_encode(['result' => 1, 'msg' => $format($exception->getMessage())], JSON_THROW_ON_ERROR);
        }

        break;
    default:
        echo json_encode(['result' => 1, 'msg' => 'Unknown action'], JSON_THROW_ON_ERROR);
}
