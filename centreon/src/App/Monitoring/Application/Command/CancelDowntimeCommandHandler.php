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

namespace App\Monitoring\Application\Command;

use App\Monitoring\Domain\Exception\DowntimeNotCancellableException;
use App\Monitoring\Domain\Exception\DowntimeNotFoundException;
use App\Monitoring\Domain\Model\Downtime\Downtime;
use App\Monitoring\Domain\Model\Downtime\DowntimeCancellationRefusalEnum;
use App\Monitoring\Domain\Repository\DowntimeRepository;
use App\Monitoring\Domain\Service\EngineCommandSenderInterface;
use App\Shared\Application\Command\AsCommandHandler;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CancelDowntimeCommandHandler
{
    public function __construct(
        private DowntimeRepository $downtimeRepository,
        private EngineCommandSenderInterface $engineCommandSender,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CancelDowntimeCommand $command): void
    {
        $downtime = $this->downtimeRepository->findOne($command->id, $command->actor);
        if (! $downtime instanceof Downtime) {
            throw new DowntimeNotFoundException($command->id);
        }

        $refusal = $downtime->cancellationRefusalAt($this->clock->now());
        if ($refusal instanceof DowntimeCancellationRefusalEnum) {
            throw new DowntimeNotCancellableException($downtime, $refusal);
        }

        $this->engineCommandSender->cancelDowntimes(new Collection([$downtime], Downtime::class));
    }
}
