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

namespace App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Media;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\MonitoringConfiguration\Application\Command\SynchronizeMediaCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSkipReasonEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaSynchronizationSummary;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaSkippedFileOutput;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Media\MediaSynchronizationOutput;
use App\Shared\Application\Command\CommandBus;
use Psr\Log\LoggerInterface;
use Webmozart\Assert\Assert;

/**
 * @implements ProcessorInterface<mixed, MediaSynchronizationOutput>
 */
final readonly class SynchronizeMediaProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private LoggerInterface $logger,
    ) {
    }

    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): MediaSynchronizationOutput
    {
        $summary = $this->commandBus->execute(new SynchronizeMediaCommand());
        Assert::isInstanceOf($summary, MediaSynchronizationSummary::class);

        $skippedByReason = array_fill_keys(array_map(static fn (MediaSkipReasonEnum $reason): string => $reason->value, MediaSkipReasonEnum::cases()), 0);
        /** @var array<string, list<string>> $loggedByReason */
        $loggedByReason = [];
        $skipped = [];
        foreach ($summary->skippedFiles as $file) {
            $reason = $file->reason->value;
            $skippedByReason[$reason]++;
            if (count($loggedByReason[$reason] ?? []) < MediaSynchronizationOutput::MAX_SKIPPED_LISTED) {
                $loggedByReason[$reason][] = "{$file->directory}/{$file->filename}" . ($file->detail === null ? '' : ": {$file->detail}");
            }
            if (count($skipped) < MediaSynchronizationOutput::MAX_SKIPPED_LISTED) {
                $skipped[] = new MediaSkippedFileOutput($file->directory, $file->filename, $reason);
            }
        }

        // one line per reason, its files capped as in the answer
        foreach ($loggedByReason as $reason => $files) {
            $this->logger->warning('Image files left out of the synchronization', [
                'reason' => $reason,
                'count' => $skippedByReason[$reason],
                'files' => $files,
            ]);
        }

        return new MediaSynchronizationOutput(
            foldersAdded: $summary->foldersAdded,
            imagesAdded: $summary->imagesAdded,
            imagesRemoved: $summary->imagesRemoved,
            filesSkipped: $summary->filesSkipped,
            skippedByReason: $skippedByReason,
            skipped: $skipped,
        );
    }
}
