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

namespace Tests\App\Shared\Infrastructure\Messenger;

use App\Shared\Application\Command\NonTransactionalCommand;
use App\Shared\Domain\Exception\ConcurrentUpdateException;
use App\Shared\Infrastructure\Messenger\DoctrineTransactionMiddleware;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Tests\App\Shared\Infrastructure\Messenger\Double\FailingStack;
use Tests\App\Shared\Infrastructure\Messenger\Double\LoggerSpy;
use Tests\App\Shared\Infrastructure\Messenger\Double\PassThroughStack;

final class DoctrineTransactionMiddlewareTest extends TestCase
{
    private Connection&MockObject $connection;

    private LoggerInterface&MockObject $logger;

    private DoctrineTransactionMiddleware $middleware;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->middleware = new DoctrineTransactionMiddleware($this->connection, $this->logger);
    }

    public function testItCommitsWhenTheHandlerSucceeds(): void
    {
        $envelope = new Envelope(new \stdClass());

        $this->connection->expects(self::once())->method('beginTransaction');
        $this->connection->expects(self::once())->method('commit');
        $this->connection->expects(self::never())->method('rollBack');

        $result = $this->middleware->handle($envelope, new PassThroughStack($envelope));

        self::assertSame($envelope, $result);
    }

    public function testItRollsBackAndRethrowsWhenTheHandlerFails(): void
    {
        $failure = new \RuntimeException('handler failed');

        $this->connection->expects(self::once())->method('beginTransaction');
        $this->connection->expects(self::never())->method('commit');
        $this->connection->expects(self::once())->method('rollBack');

        $this->expectExceptionObject($failure);

        $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($failure));
    }

    public function testItKeepsTheOriginalExceptionWhenTheServerAlreadyEndedTheTransaction(): void
    {
        // The driver refuses our own rollback with "There is no active transaction", which must not
        // replace the exception that caused it.
        $failure = new \RuntimeException('handler failed');

        $this->connection->expects(self::once())->method('rollBack')->willThrowException(
            new DriverException(new class ('There is no active transaction') extends AbstractException {
            }, null)
        );
        $this->logger->expects(self::once())->method('debug');

        $this->expectExceptionObject($failure);

        $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($failure));
    }

    public function testItRollsBackAndRethrowsTheCommitFailure(): void
    {
        // A commit refused by the server leaves nothing to roll back.
        $failure = new \RuntimeException('commit failed');

        $this->connection->method('commit')->willThrowException($failure);
        $this->connection->expects(self::once())->method('rollBack')->willThrowException(
            new DriverException(new class ('There is no active transaction') extends AbstractException {
            }, null)
        );

        $this->expectExceptionObject($failure);

        $envelope = new Envelope(new \stdClass());
        $this->middleware->handle($envelope, new PassThroughStack($envelope));
    }

    public function testItTurnsADeadlockOfTheCommitIntoAConcurrentUpdate(): void
    {
        $this->connection->method('commit')->willThrowException($this->deadlock());
        $this->connection->expects(self::once())->method('rollBack');

        $envelope = new Envelope(new \stdClass());

        $this->assertConcurrentUpdateWithoutPrevious(
            fn (): Envelope => $this->middleware->handle($envelope, new PassThroughStack($envelope)),
        );
    }

    public function testItTurnsADeadlockOfTheHandlerIntoAConcurrentUpdate(): void
    {
        $this->connection->expects(self::once())->method('rollBack');

        $this->assertConcurrentUpdateWithoutPrevious(
            fn (): Envelope => $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($this->deadlock())),
        );
    }

    public function testItTurnsALockWaitTimeoutOfTheHandlerIntoAConcurrentUpdate(): void
    {
        $timeout = new LockWaitTimeoutException(
            new class ('Lock wait timeout exceeded', '40001', 1205) extends AbstractException {
            },
            null,
        );

        $this->connection->expects(self::once())->method('rollBack');

        $this->assertConcurrentUpdateWithoutPrevious(
            fn (): Envelope => $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($timeout)),
        );
    }

    public function testItTurnsADeadlockWrappedByTheBusIntoAConcurrentUpdate(): void
    {
        $envelope = new Envelope(new \stdClass());
        $wrapped = new HandlerFailedException($envelope, [$this->deadlock()]);

        $this->connection->expects(self::once())->method('rollBack');

        $this->assertConcurrentUpdateWithoutPrevious(
            fn (): Envelope => $this->middleware->handle($envelope, new FailingStack($wrapped)),
        );
    }

    public function testItTurnsADeadlockBehindAFailedSavepointRollbackIntoAConcurrentUpdate(): void
    {
        // A deadlock inside a nested transaction: the savepoint rollback fails, with the deadlock at the end of its chain.
        $savepointFailure = $this->savepointFailure();

        $this->connection->expects(self::once())->method('rollBack');

        $this->assertConcurrentUpdateWithoutPrevious(
            fn (): Envelope => $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($savepointFailure)),
        );
    }

    public function testItLogsTheOriginalRetryableFailureAtErrorLevel(): void
    {
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);

        try {
            $middleware->handle(new Envelope(new \stdClass()), new FailingStack($this->deadlock()));
            self::fail('A ConcurrentUpdateException was expected.');
        } catch (ConcurrentUpdateException) {
            self::assertSame([], $logger->warningMessages);
            self::assertCount(1, $logger->errorMessages);
            $context = $logger->errorMessages[0]['context'];
            self::assertSame('40001', $context['sql_state'] ?? null);
            self::assertSame(\stdClass::class, $context['handler_message'] ?? null);
            self::assertSame('command.bus', $context['bus_type'] ?? null);
            self::assertNull($context['cause'] ?? null);
            $logged = $context['exception'] ?? null;
            self::assertIsArray($logged);
            /** @var array{exceptions: list<array{type: string, code: int}>} $logged */
            self::assertSame(DeadlockException::class, $logged['exceptions'][0]['type']);
            self::assertSame(1213, $logged['exceptions'][0]['code']);
        }
    }

    public function testItLogsTheOuterDbalExceptionAsCauseWhenTheRetryableOneIsBehindIt(): void
    {
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);

        try {
            $middleware->handle(new Envelope(new \stdClass()), new FailingStack($this->savepointFailure()));
            self::fail('A ConcurrentUpdateException was expected.');
        } catch (ConcurrentUpdateException) {
            $cause = $logger->errorMessages[0]['context']['cause'] ?? null;
            self::assertIsArray($cause);
            /** @var array{exceptions: list<array{type: string}>} $cause */
            self::assertSame(DriverException::class, $cause['exceptions'][0]['type']);
        }
    }

    public function testItTurnsADeadlockBehindAFailedSavepointRollbackWrappedByTheBusIntoAConcurrentUpdate(): void
    {
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);
        $envelope = new Envelope(new \stdClass());
        $wrapped = new HandlerFailedException($envelope, [$this->savepointFailure()]);

        try {
            $middleware->handle($envelope, new FailingStack($wrapped));
            self::fail('A ConcurrentUpdateException was expected.');
        } catch (ConcurrentUpdateException) {
            $cause = $logger->errorMessages[0]['context']['cause'] ?? null;
            self::assertIsArray($cause);
            /** @var array{exceptions: list<array{type: string}>} $cause */
            self::assertSame(DriverException::class, $cause['exceptions'][0]['type']);
        }
    }

    public function testItKeepsADeadlockWrappedByAnApplicationExceptionBehindAFailedSavepointRollback(): void
    {
        // The handler wrapped the deadlock before the savepoint rollback failed: that wrapping is another failure.
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);
        $applicationFailure = new \RuntimeException('vault write failed', 0, $this->deadlock());
        $failure = new DriverException(
            PdoDriverException::new(new \PDOException('SAVEPOINT DOCTRINE_2 does not exist', 0, $applicationFailure)),
            null,
        );

        try {
            $middleware->handle(new Envelope(new \stdClass()), new FailingStack($failure));
            self::fail('The savepoint failure was expected.');
        } catch (DriverException $caught) {
            self::assertSame($failure, $caught);
            self::assertSame([], $logger->errorMessages);
        }
    }

    public function testItKeepsAnApplicationExceptionThatWrapsADeadlock(): void
    {
        // A lock wait wrapped by the application (a vault failure, say) is another failure: no 409, no error log.
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);
        $failure = new \RuntimeException('vault write failed', 0, $this->deadlock());

        try {
            $middleware->handle(new Envelope(new \stdClass()), new FailingStack($failure));
            self::fail('The application exception was expected.');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
            self::assertSame([], $logger->errorMessages);
        }
    }

    public function testItRethrowsANestedConcurrentUpdateUnchanged(): void
    {
        $logger = new LoggerSpy();
        $middleware = new DoctrineTransactionMiddleware($this->connection, $logger);
        $envelope = new Envelope(new \stdClass());
        $wrapped = new HandlerFailedException($envelope, [new ConcurrentUpdateException()]);

        try {
            $middleware->handle($envelope, new FailingStack($wrapped));
            self::fail('The wrapped exception was expected.');
        } catch (HandlerFailedException $caught) {
            self::assertSame($wrapped, $caught);
            self::assertSame([], $logger->errorMessages);
        }
    }

    public function testItKeepsAHandlerFailedExceptionThatWrapsNoRetryableFailure(): void
    {
        $envelope = new Envelope(new \stdClass());
        $wrapped = new HandlerFailedException($envelope, [new \RuntimeException('handler failed')]);

        $this->expectExceptionObject($wrapped);

        $this->middleware->handle($envelope, new FailingStack($wrapped));
    }

    public function testItKeepsTheOriginalExceptionWhateverTheDbalReasonOfTheRollbackFailure(): void
    {
        $failure = new \RuntimeException('handler failed');

        $this->connection->expects(self::once())->method('rollBack')->willThrowException(
            new DriverException(new class ('Lost connection to server during query') extends AbstractException {
            }, null)
        );
        $this->logger->expects(self::once())->method('debug');

        $this->expectExceptionObject($failure);

        $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack($failure));
    }

    public function testItDoesNotAbsorbAnErrorRaisedByTheRollback(): void
    {
        // Only a DBAL failure is expected from a rollback: anything else is a bug that must surface.
        $this->connection->method('rollBack')->willThrowException(new \TypeError('unexpected'));

        $this->expectException(\TypeError::class);

        $this->middleware->handle(new Envelope(new \stdClass()), new FailingStack(new \RuntimeException('handler failed')));
    }

    public function testItDoesNotOpenATransactionForANonTransactionalCommand(): void
    {
        $envelope = new Envelope(new class () implements NonTransactionalCommand {
        });

        $this->connection->expects(self::never())->method('beginTransaction');
        $this->connection->expects(self::never())->method('commit');
        $this->connection->expects(self::never())->method('rollBack');

        $this->middleware->handle($envelope, new PassThroughStack($envelope));
    }

    private function assertConcurrentUpdateWithoutPrevious(callable $call): void
    {
        try {
            $call();
            self::fail('A ConcurrentUpdateException was expected.');
        } catch (ConcurrentUpdateException $exception) {
            self::assertNotInstanceOf(\Throwable::class, $exception->getPrevious());
        }
    }

    private function savepointFailure(): DriverException
    {
        // PHP appends the in-flight deadlock at the end of the new chain, behind a driver exception that is not
        // a DBAL exception.
        return new DriverException(
            PdoDriverException::new(new \PDOException('SAVEPOINT DOCTRINE_2 does not exist', 0, $this->deadlock())),
            null,
        );
    }

    private function deadlock(): DeadlockException
    {
        return new DeadlockException(
            new class ('Deadlock found when trying to get lock', '40001', 1213) extends AbstractException {
            },
            null,
        );
    }
}
