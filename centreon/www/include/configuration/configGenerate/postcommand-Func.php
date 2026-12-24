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

use Centreon\Domain\Gorgone\ActionLog;
use Centreon\Domain\Gorgone\Interfaces\ResponseInterface;

/**
 * Reads the outcome of a command from its Gorgone action logs.
 *
 * @param ActionLog[] $actionLogs
 *
 * @return array{status: 'ok'|'nok'|'warn', output: string}|null null while the command is still running
 */
function readCommandResult(array $actionLogs): ?array
{
    // Gorgone logs the result of each command with this code, between its begin and end logs.
    $commandResultCode = 100;
    $lastActionLog = $actionLogs === [] ? null : end($actionLogs);
    if (
        $lastActionLog === null
        || ! in_array($lastActionLog->getCode(), [ResponseInterface::STATUS_OK, ResponseInterface::STATUS_ERROR], true)
    ) {
        return null;
    }

    try {
        if ($lastActionLog->getCode() === ResponseInterface::STATUS_ERROR) {
            $data = json_decode($lastActionLog->getData(), true, 512, JSON_THROW_ON_ERROR);

            return ['status' => 'nok', 'output' => (string) ($data['message'] ?? '')];
        }

        foreach ($actionLogs as $actionLog) {
            if ($actionLog->getCode() === $commandResultCode) {
                $data = json_decode($actionLog->getData(), true, 512, JSON_THROW_ON_ERROR);
                $exitCode = $data['result']['exit_code'] ?? null;

                return [
                    'status' => $exitCode === 0 ? 'ok' : 'nok',
                    'output' => (string) ($data['result']['stdout'] ?? ''),
                ];
            }
        }
    } catch (JsonException) {
        return ['status' => 'nok', 'output' => _('Unreadable result from Gorgone')];
    }

    return ['status' => 'warn', 'output' => _('No command result from Gorgone')];
}

/**
 * Waits for commands already sent to Gorgone, all together, until each has finished or the time is up.
 *
 * @param array<int, ResponseInterface> $responses the Gorgone response of each command
 * @param float $timeout seconds given to all the commands together
 * @param (callable(int): void)|null $sleep waits the given microseconds between two checks, usleep by default
 *
 * @return array<int, array{status: 'ok'|'nok'|'warn', output: string}> the result of each command, by the same key
 */
function waitForCommandResults(array $responses, float $timeout, ?callable $sleep = null): array
{
    $sleep ??= usleep(...);
    $results = [];
    $deadline = microtime(true) + $timeout;
    while (true) {
        foreach ($responses as $key => $response) {
            if (isset($results[$key])) {
                continue;
            }
            try {
                $result = readCommandResult($response->getActionLogs());
            } catch (Throwable $exception) {
                $result = ['status' => 'nok', 'output' => $exception->getMessage()];
            }
            if ($result !== null) {
                $results[$key] = $result;
            }
        }
        if (count($results) === count($responses) || microtime(true) >= $deadline) {
            break;
        }
        $sleep(500000);
    }

    foreach (array_keys($responses) as $key) {
        $results[$key] ??= ['status' => 'nok', 'output' => _('No result from Gorgone before the timeout')];
    }

    return $results;
}
