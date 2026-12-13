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

namespace Tests\App\Monitoring\Application\Command;

use App\Monitoring\Application\Command\CancelDowntimeCommand;
use App\Monitoring\Application\Command\CancelDowntimeCommandHandler;
use App\Monitoring\Domain\Exception\DowntimeNotCancellableException;
use App\Monitoring\Domain\Exception\DowntimeNotFoundException;
use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Model\Downtime\DowntimeCancellationRefusalEnum;
use App\Monitoring\Domain\Model\Downtime\DowntimeId;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Tests\App\Monitoring\Infrastructure\Double\EngineCommandSenderSpy;
use Tests\App\Monitoring\Infrastructure\Double\FakeDowntimeRepository;
use Tests\App\Monitoring\Infrastructure\Double\TestDowntimes;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class CancelDowntimeCommandHandlerTest extends TestCase
{
    // between the default start and end of TestDowntimes
    private const NOW = 1_700_005_000;

    private FakeDowntimeRepository $downtimeRepository;

    private EngineCommandSenderSpy $engineCommandSender;

    private CancelDowntimeCommandHandler $handler;

    protected function setUp(): void
    {
        $this->downtimeRepository = new FakeDowntimeRepository();
        $this->engineCommandSender = new EngineCommandSenderSpy();
        $this->handler = new CancelDowntimeCommandHandler($this->downtimeRepository, $this->engineCommandSender, new MockClock('@' . self::NOW));
    }

    public function testItAsksTheEngineToCancelAnActiveDowntime(): void
    {
        $downtime = TestDowntimes::downtime(['id' => 5, 'started' => true]);
        $this->downtimeRepository->add($downtime);

        ($this->handler)($this->command(5));

        self::assertSame([[$downtime]], $this->engineCommandSender->cancelledDowntimes);
    }

    public function testAScheduledDowntimeCanBeCancelled(): void
    {
        $downtime = TestDowntimes::downtime(['id' => 5, 'start' => self::NOW + 60, 'end' => self::NOW + 120]);
        $this->downtimeRepository->add($downtime);

        ($this->handler)($this->command(5));

        self::assertSame([[$downtime]], $this->engineCommandSender->cancelledDowntimes);
    }

    public function testAnUnknownDowntimeIsNotFound(): void
    {
        $this->expectException(DowntimeNotFoundException::class);

        ($this->handler)($this->command(5));
    }

    public function testADowntimeOutsideTheScopeOfARestrictedActorIsNotFound(): void
    {
        $this->downtimeRepository->add(TestDowntimes::downtime(['id' => 5, 'started' => true]), inRestrictedScope: false);

        $this->expectException(DowntimeNotFoundException::class);

        try {
            ($this->handler)($this->command(5, TestActingUsers::restricted(7)));
        } finally {
            self::assertSame([], $this->engineCommandSender->cancelledDowntimes);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, DowntimeCancellationRefusalEnum, string}>
     */
    public static function provideDowntimesThatCannotBeCancelled(): iterable
    {
        yield 'finished' => [['started' => true, 'actualEnd' => self::NOW - 1], DowntimeCancellationRefusalEnum::Over, 'The downtime of the host "web-01" cannot be cancelled: it is no longer scheduled or in progress.'];

        yield 'never started, its window closed' => [['start' => self::NOW - 120, 'end' => self::NOW - 60], DowntimeCancellationRefusalEnum::Over, 'The downtime of the host "web-01" cannot be cancelled: it is no longer scheduled or in progress.'];

        yield 'cancelled' => [['cancelled' => true, 'resource' => TestDowntimes::service()], DowntimeCancellationRefusalEnum::Over, 'The downtime of the service "web-01 / ping" cannot be cancelled: it is no longer scheduled or in progress.'];

        yield 'its poller deleted' => [['started' => true, 'pollerId' => null], DowntimeCancellationRefusalEnum::PollerDeleted, 'The downtime of the host "web-01" cannot be cancelled: the poller that held it was deleted.'];

        yield 'without engine id' => [['started' => true, 'internalId' => null], DowntimeCancellationRefusalEnum::NoEngineId, 'The downtime of the host "web-01" cannot be cancelled: the engine holding it never gave it an id.'];
    }

    /**
     * @param array<string, mixed> $with
     */
    #[DataProvider('provideDowntimesThatCannotBeCancelled')]
    public function testADowntimeThatCannotBeCancelledSaysWhyNamingItsResource(array $with, DowntimeCancellationRefusalEnum $reason, string $message): void
    {
        /** @phpstan-ignore argument.type (the keys are those of TestDowntimes::downtime()) */
        $this->downtimeRepository->add(TestDowntimes::downtime(['id' => 5, ...$with]));

        try {
            ($this->handler)($this->command(5));
            self::fail('The downtime must not be cancelled.');
        } catch (DowntimeNotCancellableException $exception) {
            self::assertSame($reason, $exception->reason);
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame([], $this->engineCommandSender->cancelledDowntimes);
    }

    public function testAnEngineFailureReachesTheCaller(): void
    {
        $this->downtimeRepository->add(TestDowntimes::downtime(['id' => 5, 'started' => true]));
        $this->engineCommandSender->exception = new EngineCommandsNotSentException('centcore is not writable');

        $this->expectException(EngineCommandsNotSentException::class);

        ($this->handler)($this->command(5));
    }

    private function command(int $id, ?ActingUser $actor = null): CancelDowntimeCommand
    {
        return new CancelDowntimeCommand(new DowntimeId($id), $actor ?? TestActingUsers::unrestricted(1));
    }
}
