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

use App\Shared\Application\Command\FailsAfterCommitResultInterface;
use App\Shared\Infrastructure\Messenger\ThrowResultFailureMiddleware;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Tests\App\Shared\Infrastructure\Messenger\Double\FailingStack;
use Tests\App\Shared\Infrastructure\Messenger\Double\LoggerSpy;
use Tests\App\Shared\Infrastructure\Messenger\Double\PassThroughStack;

final class ThrowResultFailureMiddlewareTest extends TestCase
{
    public function testItLetsAResultWithoutFailureSupportPass(): void
    {
        $handled = $this->handled(new \stdClass());

        self::assertSame($handled, (new ThrowResultFailureMiddleware(new LoggerSpy()))->handle(new Envelope(new \stdClass()), new PassThroughStack($handled)));
    }

    public function testItLetsAResultWithoutFailurePass(): void
    {
        $handled = $this->handled($this->resultCarrying(null));

        self::assertSame($handled, (new ThrowResultFailureMiddleware(new LoggerSpy()))->handle(new Envelope(new \stdClass()), new PassThroughStack($handled)));
    }

    public function testItThrowsTheFailureOfTheResultAsIs(): void
    {
        $failure = new \RuntimeException('refused');

        $this->expectExceptionObject($failure);

        (new ThrowResultFailureMiddleware(new LoggerSpy()))->handle(
            new Envelope(new \stdClass()),
            new PassThroughStack($this->handled($this->resultCarrying($failure))),
        );
    }

    public function testItLogsThatTheCommandFailedAfterItsHandlerReturned(): void
    {
        $logger = new LoggerSpy();

        try {
            (new ThrowResultFailureMiddleware($logger))->handle(
                new Envelope(new \stdClass()),
                new PassThroughStack($this->handled($this->resultCarrying(new \RuntimeException('refused')))),
            );
            self::fail('The failure was expected.');
        } catch (\RuntimeException) {
            self::assertSame(
                [['message' => 'Command.bus stdClass failed after its handler returned: this dispatch did not roll its writes back', 'context' => ['handler_message' => \stdClass::class, 'bus_type' => 'command.bus']]],
                $logger->infoMessages,
            );
        }
    }

    public function testItDoesNotLogWhenTheResultCarriesNoFailure(): void
    {
        $logger = new LoggerSpy();
        $handled = $this->handled($this->resultCarrying(null));

        (new ThrowResultFailureMiddleware($logger))->handle(new Envelope(new \stdClass()), new PassThroughStack($handled));

        self::assertSame([], $logger->infoMessages);
    }

    public function testItLetsAHandlerExceptionPassUnchanged(): void
    {
        $failure = new \LogicException('handler failed');

        $this->expectExceptionObject($failure);

        (new ThrowResultFailureMiddleware(new LoggerSpy()))->handle(new Envelope(new \stdClass()), new FailingStack($failure));
    }

    private function handled(object $result): Envelope
    {
        return new Envelope(new \stdClass(), [new HandledStamp($result, 'handler')]);
    }

    private function resultCarrying(?\Throwable $failure): FailsAfterCommitResultInterface
    {
        return new readonly class ($failure) implements FailsAfterCommitResultInterface {
            public function __construct(private ?\Throwable $failure)
            {
            }

            public function failure(): ?\Throwable
            {
                return $this->failure;
            }
        };
    }
}
