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

namespace Tests\www\include\configuration\configGenerate;

use Centreon\Domain\Gorgone\ActionLog;
use Centreon\Domain\Gorgone\Interfaces\ResponseInterface;
use PHPUnit\Framework\TestCase;

// The legacy helpers live outside the Composer classmap.
require_once __DIR__ . '/../../../../../../www/include/configuration/configGenerate/postcommand-Func.php';

class PostcommandFuncTest extends TestCase
{
    public function testFinishedCommandWithExitCodeZeroIsOk(): void
    {
        $results = waitForCommandResults([$this->response($this->begin(), $this->commandResult(0, 'all good'), $this->end())], 5);

        $this->assertSame([['status' => 'ok', 'output' => 'all good']], $results);
    }

    public function testFinishedCommandWithNonZeroExitCodeIsNok(): void
    {
        $results = waitForCommandResults([$this->response($this->begin(), $this->commandResult(127, 'not found'), $this->end())], 5);

        $this->assertSame([['status' => 'nok', 'output' => 'not found']], $results);
    }

    public function testGorgoneErrorIsNokWithItsMessage(): void
    {
        $results = waitForCommandResults([$this->response($this->begin(), $this->log(ResponseInterface::STATUS_ERROR, ['message' => 'command not allowed (whitelist)']))], 5);

        $this->assertSame([['status' => 'nok', 'output' => 'command not allowed (whitelist)']], $results);
    }

    public function testFinishedCommandWithoutResultIsAWarning(): void
    {
        $results = waitForCommandResults([$this->response($this->begin(), $this->end())], 5);

        $this->assertSame('warn', $results[0]['status']);
    }

    public function testUnreadableResultIsNok(): void
    {
        $unreadable = ActionLog::create(['token' => 't', 'code' => 100, 'data' => '{not json']);
        $results = waitForCommandResults([$this->response($this->begin(), $unreadable, $this->end())], 5);

        $this->assertSame([['status' => 'nok', 'output' => 'Unreadable result from Gorgone']], $results);
    }

    public function testCommandStillRunningAtTheDeadlineIsNok(): void
    {
        $results = waitForCommandResults([$this->response($this->begin())], 0, static function (): void {});

        $this->assertSame('nok', $results[0]['status']);
    }

    public function testFailureToReadTheLogsIsNok(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getActionLogs')->willThrowException(new \RuntimeException('Gorgone unreachable'));

        $this->assertSame([['status' => 'nok', 'output' => 'Gorgone unreachable']], waitForCommandResults([$response], 5));
    }

    public function testCommandsAreAwaitedTogetherAndKeepTheirKey(): void
    {
        // The command of key 3 finishes on the second check, the one of key 7 on the first.
        $slow = $this->createMock(ResponseInterface::class);
        $slow->method('getActionLogs')->willReturnOnConsecutiveCalls(
            [$this->begin()],
            [$this->begin(), $this->commandResult(0, 'slow'), $this->end()],
        );
        $fast = $this->response($this->begin(), $this->commandResult(1, 'fast'), $this->end());
        $sleeps = 0;

        $results = waitForCommandResults([3 => $slow, 7 => $fast], 5, static function () use (&$sleeps): void {
            $sleeps++;
        });

        $this->assertSame(1, $sleeps);
        $this->assertSame(['status' => 'ok', 'output' => 'slow'], $results[3]);
        $this->assertSame(['status' => 'nok', 'output' => 'fast'], $results[7]);
    }

    public function testFinishedCommandIsNotReadAgain(): void
    {
        $finished = $this->createMock(ResponseInterface::class);
        $finished->expects($this->once())->method('getActionLogs')->willReturn([$this->begin(), $this->commandResult(0, ''), $this->end()]);
        $running = $this->createMock(ResponseInterface::class);
        $running->method('getActionLogs')->willReturnOnConsecutiveCalls([$this->begin()], [$this->begin()], [$this->begin(), $this->end()]);

        waitForCommandResults([$finished, $running], 5, static function (): void {});
    }

    private function response(ActionLog ...$actionLogs): ResponseInterface
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getActionLogs')->willReturn($actionLogs);

        return $response;
    }

    private function begin(): ActionLog
    {
        return $this->log(ResponseInterface::STATUS_BEGIN, []);
    }

    private function end(): ActionLog
    {
        return $this->log(ResponseInterface::STATUS_OK, ['message' => 'finished']);
    }

    private function commandResult(int $exitCode, string $stdout): ActionLog
    {
        return $this->log(100, ['result' => ['exit_code' => $exitCode, 'stdout' => $stdout]]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function log(int $code, array $data): ActionLog
    {
        return ActionLog::create(['token' => 't', 'code' => $code, 'data' => json_encode($data, JSON_THROW_ON_ERROR)]);
    }
}
