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

namespace Tests\App\AiConfiguration\Infrastructure\Console;

use App\AiConfiguration\Application\Command\MigrateAiProviderTokenCommand;
use App\AiConfiguration\Application\Command\RevertAiProviderTokenCommand;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Domain\Exception\AiProviderNotFoundException;
use App\AiConfiguration\Domain\Exception\AiProviderWriteFailedException;
use App\AiConfiguration\Domain\Exception\StoredApiTokenInvalidException;
use App\AiConfiguration\Domain\Exception\VaultEntryHoldsNoValidTokenException;
use App\AiConfiguration\Domain\Exception\VaultNotConfiguredException;
use App\AiConfiguration\Domain\Exception\VaultReferenceNamesNoValidEntryException;
use App\AiConfiguration\Domain\Exception\VaultWriteFailedException;
use App\AiConfiguration\Domain\Llm\Exception\ApiTokenUnavailableException;
use App\AiConfiguration\Infrastructure\Console\AiProviderTokensMover;
use App\AiConfiguration\Infrastructure\Console\AiProviderTokensReport;
use App\Shared\Domain\Exception\ConcurrentUpdateException;
use PHPUnit\Framework\TestCase;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\RecordingLogger;
use Tests\App\Shared\Double\CommandBusSpy;

final class AiProviderTokensMoverTest extends TestCase
{
    private const LOG_FILE = '/var/log/centreon/test.web.log';
    private const POINTER = ' Details are logged in ' . self::LOG_FILE . '.';
    private const UNEXPECTED = 'An unexpected error occurred: details are logged in ' . self::LOG_FILE . '.';

    private CommandBusSpy $commandBus;

    private RecordingLogger $logger;

    private AiProviderTokensMover $mover;

    protected function setUp(): void
    {
        $this->commandBus = new CommandBusSpy();
        $this->commandBus->result = 1;

        $repository = new FakeAiProviderRepository();
        $repository->add($this->aiProvider('Anthropic production'));
        $repository->add($this->aiProvider('Mistral fallback'));

        $this->logger = new RecordingLogger();
        $this->mover = new AiProviderTokensMover($this->commandBus, $repository, $this->logger, self::LOG_FILE);
    }

    public function testEachProviderMovesInItsOwnCommand(): void
    {
        $report = $this->mover->migrate();

        self::assertContainsOnlyInstancesOf(MigrateAiProviderTokenCommand::class, $this->commandBus->executed);
        self::assertCount(2, $this->commandBus->executed);
        self::assertSame(
            [['AI provider 1 "Anthropic production"', 1, null], ['AI provider 2 "Mistral fallback"', 1, null]],
            $this->linesOf($report),
        );
        self::assertFalse($report->hasFailures());
    }

    public function testTheRevertUsesItsOwnCommand(): void
    {
        $this->mover->revert();

        self::assertContainsOnlyInstancesOf(RevertAiProviderTokenCommand::class, $this->commandBus->executed);
    }

    public function testAProviderWithNothingToMoveIsNotReported(): void
    {
        $this->commandBus->result = 0;

        self::assertSame([], $this->mover->migrate()->lines);
    }

    public function testAProviderThatFailsIsReportedAndTheOthersStillMove(): void
    {
        $this->commandBus->failsFor = static fn (object $command): bool => $command instanceof MigrateAiProviderTokenCommand
            && $command->aiProviderId->value === 1;

        $report = $this->mover->migrate();

        self::assertSame(
            [
                ['AI provider 1 "Anthropic production"', 0, self::UNEXPECTED],
                ['AI provider 2 "Mistral fallback"', 1, null],
            ],
            $this->linesOf($report),
        );
        self::assertTrue($report->hasFailures());
        // the message of an unexpected error may quote a token
        self::assertStringNotContainsString('The command failed', json_encode($report->lines, \JSON_THROW_ON_ERROR));
    }

    public function testTheReasonOfAnExpectedFailureIsReported(): void
    {
        $this->commandBus->exception = new VaultNotConfiguredException();

        self::assertSame('No vault is configured.' . self::POINTER, $this->linesOf($this->mover->migrate())[0][2]);
    }

    public function testAVaultThatCanNotBeWrittenIsReportedClearly(): void
    {
        $this->commandBus->exception = VaultWriteFailedException::forMigration(new AiProviderId(1), new \RuntimeException('connection refused, token abc'));

        $line = $this->linesOf($this->mover->migrate())[0];

        self::assertStringContainsString('could not be written to the vault', (string) $line[2]);
        self::assertStringNotContainsString('abc', (string) $line[2]);
    }

    public function testADatabaseWriteThatFailedIsReportedClearly(): void
    {
        $this->commandBus->exception = AiProviderWriteFailedException::forUpdate(new AiProviderId(1));

        $line = $this->linesOf($this->mover->migrate())[0];

        self::assertSame(
            'AI provider configuration 1 was not updated: the database write failed. Check the database server log.',
            $line[2],
        );
    }

    public function testAConcurrentUpdateIsReportedWithTheRetryAdvice(): void
    {
        $this->commandBus->exception = new ConcurrentUpdateException();

        self::assertSame(
            'Another change was in progress at the same time: try again.',
            $this->linesOf($this->mover->migrate())[0][2],
        );
    }

    public function testAnEntryThatCanNotBeReadIsReported(): void
    {
        $this->commandBus->exception = ApiTokenUnavailableException::fromVault(new \RuntimeException('vault down'));

        self::assertSame(
            'The API token of this AI provider can not be read from the vault.' . self::POINTER,
            $this->linesOf($this->mover->revert())[0][2],
        );
    }

    public function testAnEntryHoldingNoValidTokenIsReportedWithAConstantMessage(): void
    {
        $this->commandBus->exception = new VaultEntryHoldsNoValidTokenException();

        self::assertSame(
            'The vault entry of this AI provider holds no valid API token: set a new API token on that provider, or delete it, then run the command again.' . self::POINTER,
            $this->linesOf($this->mover->revert())[0][2],
        );
    }

    public function testAReferenceNamingNoValidEntryIsReportedWithAConstantMessage(): void
    {
        $this->commandBus->exception = new VaultReferenceNamesNoValidEntryException();

        self::assertSame(
            'The vault reference stored for this AI provider names no valid entry: set a new API token on that provider, or delete it, then run the command again.' . self::POINTER,
            $this->linesOf($this->mover->revert())[0][2],
        );
    }

    public function testAnEntryStoredWithNoValidTokenIsReportedWithAConstantMessage(): void
    {
        $this->commandBus->exception = new StoredApiTokenInvalidException();

        self::assertSame(
            'The API token stored in the database for this AI provider is not valid: set a new API token on that provider, or delete it, then run the command again.' . self::POINTER,
            $this->linesOf($this->mover->migrate())[0][2],
        );
    }

    public function testAResultThatIsNotACountFailsThatProviderOnlyAndTheLoopGoesOn(): void
    {
        $this->commandBus->result = 'one';

        $report = $this->mover->migrate();

        self::assertCount(2, $this->commandBus->executed);
        self::assertSame(
            [
                ['AI provider 1 "Anthropic production"', 0, self::UNEXPECTED],
                ['AI provider 2 "Mistral fallback"', 0, self::UNEXPECTED],
            ],
            $this->linesOf($report),
        );
    }

    public function testAProviderDeletedMeanwhileIsSkippedNotFailed(): void
    {
        $this->commandBus->throwsFor = static fn (object $command): ?\Throwable => $command instanceof MigrateAiProviderTokenCommand
            && $command->aiProviderId->value === 1 ? new AiProviderNotFoundException(['id' => 1]) : null;

        $report = $this->mover->migrate();

        self::assertSame([['AI provider 2 "Mistral fallback"', 1, null]], $this->linesOf($report));
        self::assertFalse($report->hasFailures());
    }

    public function testAnUnreadableProviderDoesNotStopTheRevertOfTheNext(): void
    {
        $this->commandBus->throwsFor = static fn (object $command): ?\Throwable => $command instanceof RevertAiProviderTokenCommand
            && $command->aiProviderId->value === 1 ? ApiTokenUnavailableException::fromVault() : null;

        $report = $this->mover->revert();

        self::assertCount(2, $this->commandBus->executed);
        self::assertSame(
            [
                ['AI provider 1 "Anthropic production"', 0, 'The API token of this AI provider can not be read from the vault.' . self::POINTER],
                ['AI provider 2 "Mistral fallback"', 1, null],
            ],
            $this->linesOf($report),
        );
        self::assertTrue($report->hasFailures());
    }

    public function testEveryFailureIsLoggedAsAnErrorWithItsClassesAndNoMessage(): void
    {
        $this->commandBus->throwsFor = static fn (object $command): \Throwable => match (true) {
            $command instanceof MigrateAiProviderTokenCommand && $command->aiProviderId->value === 1 => VaultWriteFailedException::forMigration($command->aiProviderId, new \RuntimeException('refused, token abc')),
            default => new \LogicException('boom abc'),
        };

        $this->mover->migrate();

        self::assertSame(['error', 'error'], array_column($this->logger->records, 'level'));
        self::assertSame(
            [
                ['ai_provider_id' => 1, 'cause' => VaultWriteFailedException::class . ' < ' . \RuntimeException::class],
                ['ai_provider_id' => 2, 'cause' => \LogicException::class],
            ],
            array_column($this->logger->records, 'context'),
        );
        self::assertStringNotContainsString('abc', json_encode($this->logger->records, \JSON_THROW_ON_ERROR));
    }

    public function testAResultThatIsNotACountIsLoggedAsAnError(): void
    {
        $this->commandBus->result = 'one';

        $this->mover->migrate();

        self::assertSame(['error', 'error'], array_column($this->logger->records, 'level'));
        self::assertSame('the command returned string', $this->logger->records[0]['context']['cause']);
    }

    public function testAProviderWithNoIdIsReportedAndLoggedAsAFailure(): void
    {
        $repository = new FakeAiProviderRepository();
        $repository->aiProviders[] = $this->aiProvider('Unsaved');
        $mover = new AiProviderTokensMover($this->commandBus, $repository, $this->logger, self::LOG_FILE);

        $report = $mover->migrate();

        self::assertSame([], $this->commandBus->executed);
        self::assertSame([['AI provider "Unsaved"', 0, self::UNEXPECTED]], $this->linesOf($report));
        self::assertSame(
            [['ai_provider_id' => null, 'cause' => 'the provider has no id']],
            array_column($this->logger->records, 'context'),
        );
    }

    public function testNothingIsLoggedWhenEverythingMoves(): void
    {
        $this->mover->migrate();

        self::assertSame([], $this->logger->records);
    }

    /**
     * @return list<array{string, int, string|null}>
     */
    private function linesOf(AiProviderTokensReport $report): array
    {
        return array_map(static fn ($line): array => [$line->resource, $line->tokens, $line->error], $report->lines);
    }

    private function aiProvider(string $name): AiProvider
    {
        return new AiProvider(
            id: null,
            name: new AiProviderName($name),
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: new StoredApiToken('plain-token'),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: false,
        );
    }
}
