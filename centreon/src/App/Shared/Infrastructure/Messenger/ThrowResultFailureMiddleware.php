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

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\Command\FailsAfterCommitResultInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final readonly class ThrowResultFailureMiddleware implements MiddlewareInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * @throws \Throwable the failure carried by the handler result, once the inner middlewares have committed
     */
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $envelope = $stack->next()->handle($envelope, $stack);

        $result = $envelope->last(HandledStamp::class)?->getResult();
        if ($result instanceof FailsAfterCommitResultInterface) {
            $failure = $result->failure();
            if ($failure instanceof \Throwable) {
                // LoggingMiddleware's failure log (warning or critical) follows: say this dispatch kept the writes.
                $this->logger->info(sprintf('Command.bus %s failed after its handler returned: this dispatch did not roll its writes back', $envelope->getMessage()::class), [
                    'handler_message' => $envelope->getMessage()::class,
                    'bus_type' => 'command.bus',
                ]);

                throw $failure;
            }
        }

        return $envelope;
    }
}
