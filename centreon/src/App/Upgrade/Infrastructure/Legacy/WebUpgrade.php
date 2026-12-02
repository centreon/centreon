<?php

declare(strict_types=1);

namespace App\Upgrade\Infrastructure\Legacy;

use App\Upgrade\Application\Command\UpdateCommandHandler;
use App\Upgrade\Application\DbmsVersionValidatorInterface;
use App\Upgrade\Application\Service\TargetVersionRecorder;
use App\Upgrade\Application\UpgradeLoggerInterface;
use App\Upgrade\Domain\Exception\MigrationSetBusyException;
use App\Upgrade\Domain\Repository\UpdateRepository;
use App\Upgrade\Domain\Repository\UpdateScriptFinder;
use App\Upgrade\Infrastructure\Lock\SymfonyUpdateLocker;
use Monolog\LogRecord;
use Monolog\Logger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WebUpgrade
{
    public function __construct(
        private UpdateRepository $repository,
        private UpdateScriptFinder $scripts,
        private TargetVersionRecorder $target,
        private DbmsVersionValidatorInterface $dbms,
        private UpdateCommandHandler $handler,
        private SymfonyUpdateLocker $locker,
        private UpgradeLoggerInterface $events,
        #[Autowire(service: 'monolog.logger.upgrade')]
        private Logger $logger,
    ) {
    }

    public function preview(): array
    {
        $this->dbms->validateOrFail();
        $current = $this->repository->findCurrentVersion();
        if ($current === null || trim($current) === '') {
            throw new \RuntimeException('Cannot retrieve the installed version.');
        }
        $pending = $this->scripts->findOrderedAvailableUpdates($current);

        return [
            'current' => $current,
            'target' => $this->target->resolve($pending ? end($pending) : $current),
            'pending' => array_values($pending),
        ];
    }

    /** Execute exactly one server-selected version, or the shared finalization after all versions. */
    public function run(string $operation, array $state, callable $report): ?string
    {
        $plan = $state['versions'];
        $versions = $plan['pending'];
        $final = $operation === 'upgrade';
        $index = $final ? count($versions) : array_search(substr($operation, strlen('version:')), $versions, true);
        if ($index === false) {
            throw new \RuntimeException('Unknown update operation.');
        }
        if (! $this->locker->lockForWeb($state['id'])) {
            throw MigrationSetBusyException::updateInProgress();
        }
        try {
            $observed = $this->preview();
            $expected = $index === 0 ? $plan['current'] : $versions[$index - 1];
            if ($observed['current'] !== $expected || $observed['target'] !== $plan['target']
                || $observed['pending'] !== array_slice($versions, $index)) {
                throw new \RuntimeException('The available migrations have changed. Check the installed version.');
            }
            $this->logger->pushProcessor(static function (LogRecord $record) use ($report): LogRecord {
                $context = $record->context;
                if (isset($context['step'], $context['version'], $context['status'])) {
                    $report($context['version'] . ' / ' . $context['step'], $context['status']);
                }

                return $record;
            });
            try {
                if ($index === 0) {
                    $this->events->start($plan['current'], $plan['target']);
                }
                if (! $final) {
                    $this->handler->applyVersion($versions[$index]);
                    if ($this->repository->findCurrentVersion() !== $versions[$index]) {
                        throw new \RuntimeException('Cannot confirm the migrated version.');
                    }

                    return null;
                }
                $this->handler->finish($plan['current']);
                $version = $this->repository->findCurrentVersion();
                if ($version !== $plan['target']) {
                    throw new \RuntimeException('Cannot confirm the target version.');
                }
                $this->events->success($plan['current'], $version, (int) ((microtime(true) - $state['startedAt']) * 1000));
                $this->locker->releaseWebReservation($state['id']);

                return $version;
            } finally {
                $this->logger->popProcessor();
            }
        } catch (\Throwable $exception) {
            // Keep the reservation until the operator reconciles a failed write with the database.
            $this->events->failure($plan['current'], $plan['target'], $exception->getMessage(), $exception);
            throw $exception;
        } finally {
            $this->locker->unlock();
        }
    }
}
