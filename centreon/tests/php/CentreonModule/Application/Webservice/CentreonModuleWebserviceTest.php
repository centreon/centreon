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

namespace CentreonModule\Application\Webservice;

use Adaptation\Log\LoggerUpgrade;
use CentreonLegacy\Core\Cache\CacheClearer;
use CentreonLegacy\Core\Cache\PendingCacheClearRepository;
use CentreonLegacy\ServiceProvider as LegacyServiceProvider;
use CentreonModule\Application\DataRepresenter\UpdateAction;
use CentreonModule\Infrastructure\Entity\Module;
use CentreonModule\Infrastructure\Service\CentreonModuleService;
use CentreonModule\Infrastructure\Service\ModuleChangeGuard;
use CentreonModule\ServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Component\Lock\Store\InMemoryStore;
use Tests\CentreonLegacy\Core\Module\Double\InMemoryOptionsConnection;

class CentreonModuleWebserviceTest extends TestCase
{
    private const array BOTH_CLEARS = ['bin/console cache:clear', 'bin/console.new cache:clear'];

    /** @var CacheClearer&object{commands: list<string>} */
    private CacheClearer $cacheClearer;

    private CentreonModuleService&MockObject $moduleService;

    private CentreonModuleWebservice $webservice;

    private InMemoryOptionsConnection $options;

    private LockFactory $lockFactory;

    private int $pauses = 0;

    /** @var \Closure(int): void|null run at each pause while waiting for the update lock */
    private ?\Closure $whilePausing = null;

    protected function setUp(): void
    {
        $this->cacheClearer = new class () extends CacheClearer {
            /** @var list<string> */
            public array $commands = [];

            protected function run(array $command): void
            {
                $this->commands[] = implode(' ', $command);
            }
        };
        $this->moduleService = $this->createMock(CentreonModuleService::class);
        $this->options = new InMemoryOptionsConnection();
        $this->lockFactory = new LockFactory(new InMemoryStore());

        $this->webservice = new class () extends CentreonModuleWebservice {
            // The parent constructor opens a database connection the actions under test do not use.
            public function __construct()
            {
            }
        };
        $this->webservice->setDi($this->container($this->cacheClearer));
    }

    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function testUpdatingAModuleClearsTheCachesOnceForItAndItsDependencies(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        // Each upgrader (the module and a dependency) asks for a clear.
        $this->moduleService->method('update')->willReturnCallback(function (): Module {
            $this->cacheClearer->clear();
            $this->cacheClearer->clear();

            return $this->module('bam');
        });

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertTrue($response['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testUpdatingAModuleCanLeaveTheCachesToTheCaller(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module', 'clearCache' => '0'];
        $this->moduleService->method('update')->willReturnCallback(function (): Module {
            $this->cacheClearer->clear();

            return $this->module('bam');
        });

        $this->assertTrue($this->webservice->postUpdate()->jsonSerialize()['status']);
        $this->assertSame([], $this->cacheClearer->commands);
        $this->assertTrue($this->pendingCacheClear()->isPending(), 'Kept until the caller clears: it may never do so');
    }

    public function testAnUpdateClearsTheCachesItselfWhenItCannotLeaveThemToTheCaller(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module', 'clearCache' => '0'];
        $this->options->failOn('INSERT', new \RuntimeException('Lock wait timeout exceeded'));
        $this->moduleService->method('update')->willReturn($this->module('bam'));

        $this->assertTrue($this->webservice->postUpdate()->jsonSerialize()['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testRefusesAModuleUpdateWhileAnotherUpdateRuns(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->expects($this->never())->method('update');

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('Another update is running: try again once it ends.', $response['result']->jsonSerialize()['message']);
        $this->assertSame([], $this->cacheClearer->commands);
        $this->assertSame(59, $this->pauses, 'Given up after a minute');
    }

    public function testAModuleUpdateWaitsForAListingToClearTheCaches(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $runningClear = $this->lockFactory->createLock('update-centreon');
        $runningClear->acquire();
        $this->whilePausing = static function (int $pauses) use ($runningClear): void {
            if ($pauses === 3) {
                $runningClear->release();
            }
        };
        $this->moduleService->expects($this->once())->method('update')->willReturn($this->module('bam'));

        $this->assertTrue($this->webservice->postUpdate()->jsonSerialize()['status']);
        $this->assertSame(3, $this->pauses);
    }

    public function testRefusesAModuleUpdateWhenTheUpdateLockCannotBeTaken(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $this->lockFactory = new LockFactory($this->failingLockStore());
        $this->webservice->setDi($this->container($this->cacheClearer));
        $this->moduleService->expects($this->never())->method('update');

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertStringStartsWith('Cannot take the update lock: ', $response['result']->jsonSerialize()['message']);
    }

    public function testAModuleUpdateReleasesTheUpdateLock(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $this->moduleService->method('update')->willReturn($this->module('bam'));

        $this->webservice->postUpdate();

        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testRefusesAModuleInstallationWhileAnotherUpdateRuns(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->expects($this->never())->method('install');

        $response = $this->webservice->postInstall()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('Another update is running: try again once it ends.', $response['result']->jsonSerialize()['message']);
    }

    public function testAModuleInstallationHoldsTheUpdateLockAndReleasesIt(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $isHeld = null;
        $this->moduleService->expects($this->once())->method('install')->willReturnCallback(function () use (&$isHeld): Module {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();

            return $this->module('bam');
        });

        $this->assertTrue($this->webservice->postInstall()->jsonSerialize()['status']);
        $this->assertTrue($isHeld, 'Its dependencies may be upgraded');
        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testAFailedModuleInstallationReleasesTheUpdateLock(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $isHeld = null;
        $this->moduleService->expects($this->once())->method('install')->willReturnCallback(function () use (&$isHeld): never {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();

            throw new \Exception('install.sql failed');
        });

        $this->assertFalse($this->webservice->postInstall()->jsonSerialize()['status']);
        $this->assertTrue($isHeld);
        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testRefusesAModuleRemovalWhileAnotherUpdateRuns(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->expects($this->never())->method('remove');

        $response = $this->webservice->deleteRemove()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('Another update is running: try again once it ends.', $response['result']);
    }

    public function testAModuleRemovalHoldsTheUpdateLockAndReleasesIt(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $isHeld = null;
        $this->moduleService->expects($this->once())->method('remove')->willReturnCallback(function () use (&$isHeld): bool {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();

            return true;
        });

        $this->assertTrue($this->webservice->deleteRemove()->jsonSerialize()['status']);
        $this->assertTrue($isHeld, 'Its migration history is dropped');
        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testAFailedModuleRemovalReleasesTheUpdateLock(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $isHeld = null;
        $this->moduleService->expects($this->once())->method('remove')->willReturnCallback(function () use (&$isHeld): never {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();

            throw new \Exception('uninstall.sql failed');
        });

        $this->assertFalse($this->webservice->deleteRemove()->jsonSerialize()['status']);
        $this->assertTrue($isHeld);
        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function widgetChanges(): iterable
    {
        yield 'installation' => ['postInstall', 'install'];

        yield 'update' => ['postUpdate', 'update'];

        yield 'removal' => ['deleteRemove', 'remove'];
    }

    #[DataProvider('widgetChanges')]
    public function testRefusesAWidgetChangeWhileAnotherUpdateRuns(string $action, string $serviceMethod): void
    {
        $_GET = ['id' => 'engine-status', 'type' => 'widget'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->expects($this->never())->method($serviceMethod);

        $response = $this->webservice->{$action}()->jsonSerialize();

        $this->assertFalse($response['status']);
        $result = $response['result'];
        $message = $result instanceof UpdateAction ? $result->jsonSerialize()['message'] : $result;
        $this->assertSame('Another update is running: try again once it ends.', $message);
    }

    #[DataProvider('widgetChanges')]
    public function testAWidgetChangeHoldsTheUpdateLockAndReleasesIt(string $action, string $serviceMethod): void
    {
        $_GET = ['id' => 'engine-status', 'type' => 'widget'];
        $isHeld = null;
        $this->moduleService->expects($this->once())->method($serviceMethod)->willReturnCallback(function () use (&$isHeld, $serviceMethod): Module|bool {
            $isHeld = ! $this->lockFactory->createLock('update-centreon')->acquire();

            return $serviceMethod === 'remove' ? true : $this->module('engine-status');
        });

        $this->assertTrue($this->webservice->{$action}()->jsonSerialize()['status']);
        $this->assertTrue($isHeld, 'The platform update changes the widgets too');
        $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire());
    }

    public function testAnUnknownTypeIsRejectedWithoutWaitingForTheUpdateLock(): void
    {
        $_GET = ['id' => 'engine-status', 'type' => 'unknown'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->expects($this->once())->method('install')->willThrowException(new \Exception('Unknown type'));

        $response = $this->webservice->postInstall()->jsonSerialize();

        $this->assertSame('Unknown type', $response['result']->jsonSerialize()['message']);
        $this->assertSame(0, $this->pauses);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function malformedChanges(): iterable
    {
        foreach (['postInstall', 'postUpdate', 'deleteRemove'] as $action) {
            yield $action . ' with an id list' => [$action, ['id' => ['bam'], 'type' => 'module']];

            yield $action . ' with a type list' => [$action, ['id' => 'bam', 'type' => ['module']]];
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('malformedChanges')]
    public function testRefusesAChangeWhoseIdOrTypeIsNotAString(string $action, array $query): void
    {
        $_GET = $query;
        // Taking the lock would fail: the message proves it is not tried.
        $this->lockFactory = new LockFactory($this->failingLockStore());
        $this->webservice->setDi($this->container($this->cacheClearer));
        $this->moduleService->expects($this->never())->method($this->anything());

        $response = $this->webservice->{$action}()->jsonSerialize();

        $this->assertFalse($response['status']);
        $result = $response['result'];
        $message = $result instanceof UpdateAction ? $result->jsonSerialize()['message'] : $result;
        $this->assertSame('The "id" and "type" parameters must be strings', $message);
    }

    public function testLogsAChangeRefusedWhileAnotherUpdateRuns(): void
    {
        $_GET = ['id' => 'engine-status', 'type' => 'widget'];
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $logFile = LoggerUpgrade::logFile();
        $offset = is_file($logFile) ? (int) filesize($logFile) : 0;

        $this->webservice->postInstall();

        $this->assertStringContainsString(
            'upgrade.WARNING: Change of the "engine-status" widget refused: another update is running',
            (string) file_get_contents($logFile, offset: $offset),
        );
    }

    public function testUpdatingAWidgetDoesNotClearTheCaches(): void
    {
        $_GET = ['id' => 'engine-status', 'type' => 'widget'];
        $this->moduleService->method('update')->willReturn($this->module('engine-status'));

        $this->assertTrue($this->webservice->postUpdate()->jsonSerialize()['status']);
        $this->assertSame([], $this->cacheClearer->commands);
    }

    public function testAFailingUpdateReportsTheErrorAndStillClearsTheCachesForTheUpgradedDependencies(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $this->moduleService->method('update')->willThrowException(new \Exception('upgrade.sql failed'));

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('upgrade.sql failed', $response['result']->jsonSerialize()['message']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testASuccessfulUpdateIsReportedAsFailedWhenTheCacheCannotBeCleared(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $this->moduleService->method('update')->willReturn($this->module('bam'));
        $this->webservice->setDi($this->container($this->failingCacheClearer()));

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('The module was updated, but the cache could not be cleared: cache:clear failed', $response['result']->jsonSerialize()['message']);
    }

    public function testAnUpdateFailingWithAnErrorStillClearsTheCaches(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module'];
        $this->moduleService->method('update')->willThrowException(new \TypeError('upgrade.php failed'));

        $response = $this->webservice->postUpdate()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('upgrade.php failed', $response['result']->jsonSerialize()['message']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testAFailingUpdateOfABatchLeavesTheCachesToTheCaller(): void
    {
        $_GET = ['id' => 'bam', 'type' => 'module', 'clearCache' => '0'];
        $this->moduleService->method('update')->willThrowException(new \Exception('upgrade.sql failed'));

        $this->assertFalse($this->webservice->postUpdate()->jsonSerialize()['status']);
        $this->assertSame([], $this->cacheClearer->commands);
    }

    public function testClearingTheCachesEndsABatch(): void
    {
        $this->pendingCacheClear()->markPending();

        $response = $this->webservice->postClearCache()->jsonSerialize();

        $this->assertTrue($response['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
        $this->assertFalse($this->pendingCacheClear()->isPending());
    }

    public function testListingClearsTheCachesABatchLeftPending(): void
    {
        $this->pendingCacheClear()->markPending();
        $this->moduleService->method('getList')->willReturn([]);

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
        $this->assertFalse($this->pendingCacheClear()->isPending());
    }

    public function testListingLeavesThePendingClearToARunningUpdate(): void
    {
        $this->pendingCacheClear()->markPending();
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();
        $this->moduleService->method('getList')->willReturn([]);

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
        $this->assertSame([], $this->cacheClearer->commands);
        $this->assertTrue($this->pendingCacheClear()->isPending());
    }

    public function testEndingABatchDuringAnUpdateLeavesTheClearPending(): void
    {
        $this->pendingCacheClear()->markPending();
        $runningUpdate = $this->lockFactory->createLock('update-centreon');
        $runningUpdate->acquire();

        $response = $this->webservice->postClearCache()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame(
            'Another update is running: the cache will be cleared on the next listing of the extensions',
            $response['result']->jsonSerialize()['message']
        );
        $this->assertSame([], $this->cacheClearer->commands);
        $this->assertTrue($this->pendingCacheClear()->isPending(), 'The next listing clears');
    }

    public function testEndingABatchWaitsForAListingToClearTheCaches(): void
    {
        $this->pendingCacheClear()->markPending();
        $runningClear = $this->lockFactory->createLock('update-centreon');
        $runningClear->acquire();
        $this->whilePausing = static function () use ($runningClear): void {
            $runningClear->release();
        };

        $this->assertTrue($this->webservice->postClearCache()->jsonSerialize()['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testTheClearStaysPendingUntilTheCachesAreCleared(): void
    {
        $options = $this->options;
        $isPendingDuringTheClear = new \ArrayObject();
        $this->webservice->setDi($this->container(new class ($options, $isPendingDuringTheClear) extends CacheClearer {
            public function __construct(private InMemoryOptionsConnection $options, private \ArrayObject $isPendingDuringTheClear)
            {
            }

            protected function run(array $command): void
            {
                $this->isPendingDuringTheClear[] = (new PendingCacheClearRepository($this->options))->isPending();
            }
        }));
        $this->pendingCacheClear()->markPending();

        $this->assertTrue($this->webservice->postClearCache()->jsonSerialize()['status']);
        $this->assertSame([true, true], $isPendingDuringTheClear->getArrayCopy());
        $this->assertFalse($this->pendingCacheClear()->isPending());
    }

    public function testClearsTheCachesEvenWhenThePendingClearCannotBeForgotten(): void
    {
        $this->pendingCacheClear()->markPending();
        $this->options->failOn('DELETE', new \RuntimeException('Lock wait timeout exceeded'));

        $this->assertTrue($this->webservice->postClearCache()->jsonSerialize()['status']);
        $this->assertSame(self::BOTH_CLEARS, $this->cacheClearer->commands);
    }

    public function testListingReleasesTheUpdateLockBeforeListing(): void
    {
        $this->pendingCacheClear()->markPending();
        $this->moduleService->method('getList')->willReturnCallback(function (): array {
            $this->assertTrue($this->lockFactory->createLock('update-centreon')->acquire(), 'A module update may start');

            return [];
        });

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
    }

    public function testListingWithNothingPendingLeavesTheUpdateLockAlone(): void
    {
        $lockFactory = new class (new InMemoryStore()) extends LockFactory {
            public int $locksCreated = 0;

            public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
            {
                ++$this->locksCreated;

                return parent::createLock($resource, $ttl, $autoRelease);
            }
        };
        $this->lockFactory = $lockFactory;
        $this->webservice->setDi($this->container($this->cacheClearer));
        $this->moduleService->method('getList')->willReturn([]);

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
        $this->assertSame(0, $lockFactory->locksCreated);
    }

    public function testRefusesToClearTheCachesWhenTheUpdateLockCannotBeTaken(): void
    {
        $this->lockFactory = new LockFactory($this->failingLockStore());
        $this->webservice->setDi($this->container($this->cacheClearer));

        $response = $this->webservice->postClearCache()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertStringStartsWith('Cannot take the update lock: ', $response['result']->jsonSerialize()['message']);
        $this->assertSame([], $this->cacheClearer->commands);
    }

    public function testListingDoesNotClearTheCachesWhenNothingIsPending(): void
    {
        $this->moduleService->method('getList')->willReturn([]);

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
        $this->assertSame([], $this->cacheClearer->commands);
    }

    public function testListingStillListsWhenThePendingClearFails(): void
    {
        $this->webservice->setDi($this->container($this->failingCacheClearer()));
        $this->pendingCacheClear()->markPending();
        $this->moduleService->method('getList')->willReturn([]);

        $this->assertTrue($this->webservice->getList()->jsonSerialize()['status']);
        $this->assertTrue($this->pendingCacheClear()->isPending(), 'Kept for the next listing');
    }

    public function testACacheClearFailureIsReported(): void
    {
        $this->webservice->setDi($this->container($this->failingCacheClearer()));

        $response = $this->webservice->postClearCache()->jsonSerialize();

        $this->assertFalse($response['status']);
        $this->assertSame('cache:clear failed', $response['result']->jsonSerialize()['message']);
        $this->assertTrue($this->pendingCacheClear()->isPending(), 'Kept for the next listing');
    }

    private function pause(): void
    {
        ++$this->pauses;
        if ($this->whilePausing !== null) {
            ($this->whilePausing)($this->pauses);
        }
    }

    private function module(string $id): Module
    {
        $module = new Module();
        $module->setId($id);
        $module->setName($id);

        return $module;
    }

    private function container(CacheClearer $cacheClearer): Container
    {
        $container = new Container();
        $container[ServiceProvider::CENTREON_MODULE] = $this->moduleService;
        $container[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER] = $cacheClearer;
        $container[LegacyServiceProvider::CENTREON_LEGACY_PENDING_CACHE_CLEAR] = new PendingCacheClearRepository($this->options);
        $container[LegacyServiceProvider::CENTREON_LEGACY_LOCK_FACTORY] = $this->lockFactory;
        $container[ServiceProvider::CENTREON_MODULE_CHANGE_GUARD] = fn (Container $container): ModuleChangeGuard => new ModuleChangeGuard(
            $container[LegacyServiceProvider::CENTREON_LEGACY_LOCK_FACTORY],
            $container[LegacyServiceProvider::CENTREON_LEGACY_PENDING_CACHE_CLEAR],
            $container[LegacyServiceProvider::CENTREON_LEGACY_CACHE_CLEARER],
            $this->pause(...),
        );

        return $container;
    }

    private function pendingCacheClear(): PendingCacheClearRepository
    {
        return new PendingCacheClearRepository($this->options);
    }

    private function failingLockStore(): PersistingStoreInterface
    {
        return new class () implements PersistingStoreInterface {
            public function save(Key $key): void
            {
                throw new LockAcquiringException('sem_get failed');
            }

            public function delete(Key $key): void
            {
            }

            public function exists(Key $key): bool
            {
                return false;
            }

            public function putOffExpiration(Key $key, float $ttl): void
            {
            }
        };
    }

    private function failingCacheClearer(): CacheClearer
    {
        return new class () extends CacheClearer {
            protected function run(array $command): void
            {
                throw new \Symfony\Component\Process\Exception\RuntimeException('cache:clear failed');
            }
        };
    }
}
