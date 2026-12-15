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

namespace App\AiConfiguration\Infrastructure\Console;

use App\AiConfiguration\Application\Command\MigrateAiProviderTokenCommand;
use App\AiConfiguration\Application\Command\RevertAiProviderTokenCommand;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\StoredApiTokenInvalidException;
use App\AiConfiguration\Domain\Exception\VaultEntryHoldsNoValidTokenException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultReferenceNamesNoValidEntryException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
use App\AiConfiguration\Domain\Repository\AiProviderRepository;
use App\Shared\Application\Command\CommandBus;
use App\Shared\Domain\Exception\ConcurrentUpdateException;
use App\Shared\Domain\Exception\MissingIdException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Moves the API token of every provider, one command (and one transaction) per provider. A provider
 * that fails is reported, and the others still move.
 */
final readonly class AiProviderTokensMover
{
    public function __construct(
        private CommandBus $commandBus,
        private AiProviderRepository $repository,
        private LoggerInterface $logger,
        #[Autowire('%kernel.logs_dir%/%kernel.environment%.web.log')]
        private string $logFile,
    ) {
    }

    public function migrate(): AiProviderTokensReport
    {
        return $this->move(static fn (AiProviderId $id): object => new MigrateAiProviderTokenCommand($id));
    }

    public function revert(): AiProviderTokensReport
    {
        return $this->move(static fn (AiProviderId $id): object => new RevertAiProviderTokenCommand($id));
    }

    /**
     * @param callable(AiProviderId): object $command
     */
    private function move(callable $command): AiProviderTokensReport
    {
        $report = new AiProviderTokensReport();
        foreach ($this->repository->findAll(null) as $aiProvider) {
            try {
                $id = $aiProvider->id();
            } catch (MissingIdException) {
                $this->logFailure(null, 'the provider has no id');
                $report->failed(sprintf('AI provider "%s"', $aiProvider->name()->value), $this->unexpectedError());

                continue;
            }
            $label = $this->label($aiProvider, $id);

            try {
                $moved = $this->commandBus->execute($command($id));
            } catch (AiProviderNotFoundException) {
                // deleted since the list was read: nothing left to move
                continue;
            } catch (
                VaultNotConfiguredException|StoredApiTokenInvalidException|VaultWriteFailedException|ApiTokenUnavailableException|VaultEntryHoldsNoValidTokenException|VaultReferenceNamesNoValidEntryException $exception
            ) {
                $this->logFailure($id, $this->classChain($exception));
                // their messages never quote a token: safe to print
                $report->failed($label, sprintf('%s. Details are logged in %s.', rtrim($exception->getMessage(), '.'), $this->logFile));

                continue;
            } catch (ConcurrentUpdateException $exception) {
                // fixed message telling the operator to retry: safe to print
                $this->logFailure($id, $this->classChain($exception));
                $report->failed($label, rtrim($exception->getMessage(), '.') . '.');

                continue;
            } catch (AiProviderWriteFailedException $exception) {
                // the driver exception is not kept, so the log has no more details
                $this->logFailure($id, $this->classChain($exception));
                $report->failed($label, sprintf('%s. Check the database server log.', rtrim($exception->getMessage(), '.')));

                continue;
            } catch (\Throwable $exception) {
                // its message may quote a token, so it is not printed
                $this->logFailure($id, $this->classChain($exception));
                $report->failed($label, $this->unexpectedError());

                continue;
            }
            if (! \is_int($moved)) {
                $this->logFailure($id, 'the command returned ' . get_debug_type($moved));
                $report->failed($label, $this->unexpectedError());

                continue;
            }
            if ($moved > 0) {
                $report->moved($label, $moved);
            }
        }

        return $report;
    }

    private function unexpectedError(): string
    {
        return sprintf('An unexpected error occurred: details are logged in %s.', $this->logFile);
    }

    /**
     * The bus logs the full chain, at critical, or at warning for an expected failure, which the web log keeps
     * only once an error flushes its buffer: hence error here. No message: it may quote a token.
     */
    private function logFailure(?AiProviderId $id, string $cause): void
    {
        $this->logger->error('An AI provider API token could not be moved.', [
            'ai_provider_id' => $id?->value,
            'cause' => $cause,
        ]);
    }

    private function classChain(\Throwable $exception): string
    {
        $classes = [];
        for ($current = $exception; $current instanceof \Throwable; $current = $current->getPrevious()) {
            $classes[] = $current::class;
        }

        return implode(' < ', $classes);
    }

    private function label(AiProvider $aiProvider, AiProviderId $id): string
    {
        return sprintf('AI provider %d "%s"', $id->value, $aiProvider->name()->value);
    }
}
