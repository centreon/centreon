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

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProvider;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderTypeEnum;
use App\AiConfiguration\Domain\Aggregate\AiProvider\EndpointUrl;
use App\AiConfiguration\Domain\Aggregate\AiProvider\ModelName;
use App\AiConfiguration\Domain\Aggregate\AiProvider\StoredApiToken;
use App\AiConfiguration\Infrastructure\Console\AiProviderTokensMover;
use App\AiConfiguration\Infrastructure\Console\MigrateAiProviderTokensConsoleCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tests\App\AiConfiguration\Infrastructure\Double\FakeAiProviderRepository;
use Tests\App\AiConfiguration\Infrastructure\Double\RecordingLogger;
use Tests\App\Shared\Double\CommandBusSpy;
use Tests\App\Shared\Double\FakeVault;

final class MigrateAiProviderTokensConsoleCommandTest extends TestCase
{
    private const LOG_FILE = '/var/log/centreon/test.web.log';

    private FakeVault $vault;

    private CommandBusSpy $commandBus;

    private BufferedOutput $output;

    private MigrateAiProviderTokensConsoleCommand $command;

    protected function setUp(): void
    {
        $this->vault = new FakeVault();
        $this->commandBus = new CommandBusSpy();
        $this->commandBus->result = 1;

        $repository = new FakeAiProviderRepository();
        $repository->add(new AiProvider(
            id: null,
            name: new AiProviderName('Anthropic production'),
            type: AiProviderTypeEnum::Anthropic,
            endpointUrl: new EndpointUrl('https://api.anthropic.com'),
            apiToken: new StoredApiToken('a-token-that-never-leaks'),
            defaultModel: new ModelName('claude-sonnet-4-6'),
            fastModel: null,
            description: null,
            isActivated: false,
        ));
        $this->output = new BufferedOutput();
        $this->command = new MigrateAiProviderTokensConsoleCommand(
            new AiProviderTokensMover($this->commandBus, $repository, new RecordingLogger(), self::LOG_FILE),
            $this->vault,
        );
    }

    public function testItIsNamedAsTheCredentialScriptsDiscoverIt(): void
    {
        $attributes = (new \ReflectionClass(MigrateAiProviderTokensConsoleCommand::class))->getAttributes(AsCommand::class);

        self::assertCount(1, $attributes);
        self::assertSame('vault:migrate-credentials:ai-providers', $attributes[0]->newInstance()->name);
    }

    public function testItRefusesToRunWithoutAVault(): void
    {
        $this->vault->vaultEnabled = false;

        self::assertSame(Command::FAILURE, $this->runCommand());

        self::assertStringContainsString('No vault is configured', $this->output->fetch());
        self::assertSame([], $this->commandBus->executed);
    }

    public function testItReportsEachProviderThatMoved(): void
    {
        self::assertSame(Command::SUCCESS, $this->runCommand());

        $output = $this->output->fetch();
        self::assertStringContainsString('OK  AI provider 1 "Anthropic production"', $output);
        self::assertStringContainsString('Tokens: 1', $output);
        self::assertStringNotContainsString('a-token-that-never-leaks', $output);
    }

    public function testItSaysWhenThereIsNothingToMove(): void
    {
        $this->commandBus->result = 0;

        self::assertSame(Command::SUCCESS, $this->runCommand());

        self::assertStringContainsString('No AI provider API token to move.', $this->output->fetch());
    }

    public function testAProviderThatFailsMakesTheCommandFail(): void
    {
        $this->commandBus->throws = true;

        self::assertSame(Command::FAILURE, $this->runCommand());

        $output = $this->output->fetch();
        self::assertStringContainsString('ERROR  AI provider 1 "Anthropic production"', $output);
        self::assertStringContainsString('An unexpected error occurred: details are logged in ' . self::LOG_FILE . '.', $output);
        self::assertStringNotContainsString('The command failed', $output);
    }

    private function runCommand(): int
    {
        return ($this->command)(new SymfonyStyle(new ArrayInput([]), $this->output));
    }
}
