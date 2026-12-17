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

namespace CentreonModule\Application\Webservice;

use Adaptation\Log\LoggerUpgrade;
use Centreon\Application\DataRepresenter\Bulk;
use Centreon\Application\DataRepresenter\Response;
use Centreon\Infrastructure\Webservice;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Application\DataRepresenter\ModuleDetailEntity;
use CentreonModule\Application\DataRepresenter\ModuleEntity;
use CentreonModule\Application\DataRepresenter\UpdateAction;
use CentreonModule\Infrastructure\Service\CentreonModuleService;
use CentreonModule\Infrastructure\Source\ModuleSource;
use CentreonModule\ServiceProvider;
use Composer\InstalledVersions;
use Symfony\Component\Lock\LockInterface;

class CentreonModuleWebservice extends Webservice\WebServiceAbstract implements Webservice\WebserviceAutorizeRestApiInterface
{
    private const int UPDATE_LOCK_ATTEMPTS = 60;

    /**
     * Authorize to access to the action.
     *
     * @param string $action The action name
     * @param \CentreonUser $user The current user
     * @param bool $isInternal If the api is call in internal
     *
     * @return bool If the user has access to the action
     */
    public function authorize($action, $user, $isInternal = false)
    {
        return ! (! $user->admin && $user->access->page('50709') === 0);
    }

    /**
     * Get list of modules and widgets
     *
     * @throws \RestBadRequestException
     *
     * @return Response
     */
    public function getList()
    {
        // extract post payload
        $request = $this->query();

        $search = isset($request['search']) && $request['search'] ? $request['search'] : null;
        $installed = $request['installed'] ?? null;
        $updated = $request['updated'] ?? null;
        $typeList = isset($request['types']) ? (array) $request['types'] : null;

        if ($installed && strtolower($installed) === 'true') {
            $installed = true;
        } elseif ($installed && strtolower($installed) === 'false') {
            $installed = false;
        } elseif ($installed) {
            $installed = null;
        }

        if ($updated && strtolower($updated) === 'true') {
            $updated = true;
        } elseif ($updated && strtolower($updated) === 'false') {
            $updated = false;
        } elseif ($updated) {
            $updated = null;
        }

        // Clears what an interrupted batch left pending.
        try {
            if ($this->pendingCacheClear()->isPending()) {
                $lock = $this->updateLock();
                // Skipped during an update: its batch clears last.
                if ($lock->acquire()) {
                    try {
                        $this->clearCache();
                    } finally {
                        $lock->release();
                    }
                }
            }
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                'Running the cache clear a batch of module updates left pending failed',
                $e
            );
        }

        $list = $this->getDi()[ServiceProvider::CENTREON_MODULE]
            ->getList($search, $installed, $updated, $typeList);

        $result = new Bulk($list, null, null, null, ModuleEntity::class);

        return new Response($result);
    }

    /**
     * Get details of module/widget
     *
     * @throws \RestBadRequestException
     *
     * @return Response
     */
    public function getDetails()
    {
        // extract post payload
        $request = $this->query();

        $id = isset($request['id']) && $request['id'] ? $request['id'] : null;
        $type = $request['type'] ?? null;

        $detail = $this->getDi()[ServiceProvider::CENTREON_MODULE]
            ->getDetail($id, $type);

        $result = null;
        $status = false;

        if ($detail !== null) {
            $result = new ModuleDetailEntity($detail);
            $status = true;
        }

        return new Response($result, $status);
    }

    /**
     * Install module or widget
     *
     * @throws \RestBadRequestException
     *
     * @return Response
     */
    public function postInstall()
    {
        // extract post payload
        $request = $this->query();

        $id = isset($request['id']) && $request['id'] ? $request['id'] : '';
        $type = $request['type'] ?? '';

        if ($type === ModuleSource::TYPE) {
            try {
                // Released on return.
                $lock = $this->lockModuleChanges($id);
            } catch (\RuntimeException $e) {
                return new Response(new UpdateAction(null, $e->getMessage()), false);
            }
        }

        $status = false;
        $result = null;
        $entity = null;

        /**
         * @var CentreonModuleService
         */
        $moduleService = $this->getDi()[ServiceProvider::CENTREON_MODULE];

        try {
            $entity = $moduleService->install($id, $type);
        } catch (\Exception $e) {
            $result = new UpdateAction(null, $e->getMessage());
        }

        if ($entity !== null) {
            $result = new UpdateAction($entity);
            $status = true;
        }

        return new Response($result, $status);
    }

    /**
     * Update module or widget
     *
     * @throws \RestBadRequestException
     *
     * @return Response
     */
    public function postUpdate()
    {
        // extract post payload
        $request = $this->query();

        $id = isset($request['id']) && $request['id'] ? $request['id'] : '';
        $type = $request['type'] ?? '';

        if ($type === ModuleSource::TYPE) {
            try {
                // Released on return.
                $lock = $this->lockModuleChanges($id);
            } catch (\RuntimeException $e) {
                return new Response(new UpdateAction(null, $e->getMessage()), false);
            }
        }

        $status = false;
        $result = null;
        $entity = null;

        /** @var CentreonModuleService $moduleService */
        $moduleService = $this->getDi()[ServiceProvider::CENTREON_MODULE];
        /** @var CacheClearer $cacheClearer */
        $cacheClearer = $this->getDi()[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER];
        $clearsCache = $type === ModuleSource::TYPE && (($request['clearCache'] ?? '1') !== '0' || ! $this->deferCacheClear($id));

        try {
            // One clear for the module and its dependencies.
            $entity = $cacheClearer->suspended(static fn () => $moduleService->update($id, $type));
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                sprintf('The update of the "%s" %s failed', $id, $type),
                $e
            );
            $result = new UpdateAction(null, $e->getMessage());
        }

        // Even after a failure: dependencies may be upgraded.
        if ($clearsCache) {
            try {
                $this->clearCache();
            } catch (\Throwable $e) {
                LoggerUpgrade::create()->error(
                    InstalledVersions::getRootPackage()['pretty_version'],
                    sprintf('Clearing the cache after the update of the "%s" module failed', $id),
                    $e
                );
                // When the update passed, report the cache failure instead.
                $result ??= new UpdateAction(null, $entity !== null ? 'The module was updated, but the cache could not be cleared: ' . $e->getMessage() : $e->getMessage());
            }
        }

        if ($entity !== null && $result === null) {
            $result = new UpdateAction($entity);
            $status = true;
        }

        return new Response($result, $status);
    }

    /**
     * @return Response
     */
    public function postClearCache()
    {
        try {
            $lock = $this->updateLock();
            $isLocked = $this->waitForUpdateLock($lock);
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                'Cannot take the update lock to clear the cache',
                $e
            );

            return new Response(new UpdateAction(null, 'Cannot take the update lock: ' . $e->getMessage()), false);
        }
        if (! $isLocked) {
            // Clearing during an update would race with it.
            LoggerUpgrade::create()->info(
                InstalledVersions::getRootPackage()['pretty_version'],
                'Another update is running: the cache clear is left pending for the next listing'
            );

            return new Response(
                new UpdateAction(
                    null,
                    'Another update is running: the cache will be cleared on the next listing of the extensions'
                ),
                false
            );
        }

        try {
            $this->clearCache();
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                'Clearing the cache after updating the modules failed',
                $e
            );

            return new Response(new UpdateAction(null, $e->getMessage()), false);
        }

        return new Response(null);
    }

    /**
     * Remove module or widget
     *
     * @throws \RestBadRequestException
     *
     * @return Response
     */
    public function deleteRemove()
    {
        // extract post payload
        $request = $this->query();

        $id = isset($request['id']) && $request['id'] ? $request['id'] : '';
        $type = $request['type'] ?? '';

        if ($type === ModuleSource::TYPE) {
            try {
                // Released on return.
                $lock = $this->lockModuleChanges($id);
            } catch (\RuntimeException $e) {
                return new Response($e->getMessage(), false);
            }
        }

        $status = false;
        $result = null;

        try {
            $this->getDi()[ServiceProvider::CENTREON_MODULE]
                ->remove($id, $type);

            $status = true;
        } catch (\Exception $e) {
            $result = $e->getMessage();
        }

        return new Response($result, $status);
    }

    /**
     * Name of web service object.
     *
     * @return string
     */
    public static function getName(): string
    {
        return 'centreon_module';
    }

    /**
     * Between two attempts to take the update lock.
     */
    protected function pause(): void
    {
        sleep(1);
    }

    /**
     * Recorded before the update: the batch may never send its final clear.
     *
     * @return bool false when it cannot be recorded, so the update clears the cache itself
     */
    private function deferCacheClear(string $module): bool
    {
        try {
            $this->pendingCacheClear()->markPending();

            return true;
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                sprintf('Deferring the cache clear of the "%s" module update failed', $module),
                $e
            );

            return false;
        }
    }

    private function clearCache(): void
    {
        $pendingCacheClear = $this->pendingCacheClear();
        try {
            $this->getDi()[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER]->clear();
        } catch (\Throwable $e) {
            try {
                $pendingCacheClear->markPending();
            } catch (\Throwable $markFailure) {
                LoggerUpgrade::create()->error(InstalledVersions::getRootPackage()['pretty_version'], $markFailure->getMessage(), $markFailure);
            }

            throw $e;
        }

        // After the clear: a killed worker leaves it pending for the next listing.
        try {
            $pendingCacheClear->forget();
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->warning(InstalledVersions::getRootPackage()['pretty_version'], $e->getMessage(), $e);
        }
    }

    /**
     * Shared with the platform update.
     */
    private function updateLock(): LockInterface
    {
        return $this->getDi()[LegacyServiceProvider::CENTREON_LEGACY_LOCK_FACTORY]->createLock('update-centreon');
    }

    /**
     * Concurrent changes of a module would replay its scripts or drop its migration history.
     *
     * @throws \RuntimeException with the reason the lock is not taken
     */
    private function lockModuleChanges(string $module): LockInterface
    {
        try {
            $lock = $this->updateLock();
            $isLocked = $this->waitForUpdateLock($lock);
        } catch (\Throwable $e) {
            LoggerUpgrade::create()->error(
                InstalledVersions::getRootPackage()['pretty_version'],
                sprintf('Cannot take the update lock for the "%s" module', $module),
                $e
            );

            throw new \RuntimeException('Cannot take the update lock: ' . $e->getMessage(), 0, $e);
        }
        if (! $isLocked) {
            throw new \RuntimeException('Another update is running: try again once it ends.');
        }

        return $lock;
    }

    /**
     * Waits up to a minute: enough for a listing's cache clear, not for a platform update.
     */
    private function waitForUpdateLock(LockInterface $lock): bool
    {
        for ($attempt = 1; ! $lock->acquire(); ++$attempt) {
            if ($attempt === self::UPDATE_LOCK_ATTEMPTS) {
                return false;
            }
            $this->pause();
        }

        return true;
    }

    private function pendingCacheClear(): PendingCacheClearRepository
    {
        return $this->getDi()[LegacyServiceProvider::CENTREON_LEGACY_PENDING_CACHE_CLEAR];
    }
}
