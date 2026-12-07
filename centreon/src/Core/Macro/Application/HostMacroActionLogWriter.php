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

namespace Core\Macro\Application;

use Core\ActionLog\Application\Repository\WriteActionLogRepositoryInterface;
use Core\ActionLog\Domain\Model\ActionLog;
use Core\Common\Domain\Exception\RepositoryException;
use Core\Macro\Domain\Model\Macro;
use Core\Macro\Domain\Model\MacroDifference;

/**
 * Writes the macros of a host or host template in the action log (Administration > Logs) when they change.
 *
 * The details use the fields of the legacy forms (macroInput, macroValue, refMacroPassword) so that the changes
 * read the same way whatever saved the host.
 */
final class HostMacroActionLogWriter
{
    public function __construct(private readonly WriteActionLogRepositoryInterface $writeActionLogRepository)
    {
    }

    /**
     * @param int $hostId host or host template ID
     * @param string $hostName
     * @param int $userId
     * @param array<string,Macro> $directMacrosBefore macros stored on the host before the update
     * @param array<string,Macro> $requestedMacros macros sent in the request, in their display order
     * @param MacroDifference $macrosDiff
     *
     * @throws RepositoryException
     */
    public function write(
        int $hostId,
        string $hostName,
        int $userId,
        array $directMacrosBefore,
        array $requestedMacros,
        MacroDifference $macrosDiff,
    ): void {
        $hasChanged = $macrosDiff->addedMacros !== []
            || $macrosDiff->updatedMacros !== []
            || $macrosDiff->removedMacros !== [];
        if (! $hasChanged) {
            return;
        }

        $actionLog = new ActionLog(
            ActionLog::OBJECT_TYPE_HOST,
            $hostId,
            $hostName,
            ActionLog::ACTION_TYPE_CHANGE,
            $userId,
        );
        $actionLog->setId($this->writeActionLogRepository->addAction($actionLog));
        $this->writeActionLogRepository->addActionDetails(
            $actionLog,
            $this->formatMacros($this->findDirectMacrosAfter($directMacrosBefore, $requestedMacros, $macrosDiff))
        );
    }

    /**
     * Same selection as MacroManager::setOrder(): the requested macros stored on the host, inherited ones excluded.
     *
     * @param array<string,Macro> $directMacrosBefore
     * @param array<string,Macro> $requestedMacros
     * @param MacroDifference $macrosDiff
     *
     * @return list<Macro>
     */
    private function findDirectMacrosAfter(
        array $directMacrosBefore,
        array $requestedMacros,
        MacroDifference $macrosDiff,
    ): array {
        $directMacrosAfter = [];
        foreach ($requestedMacros as $macroName => $macro) {
            if (isset($macrosDiff->addedMacros[$macroName]) || isset($macrosDiff->updatedMacros[$macroName])) {
                $directMacrosAfter[] = $macro;
            } elseif (isset($macrosDiff->unchangedMacros[$macroName], $directMacrosBefore[$macroName])) {
                $directMacrosAfter[] = $directMacrosBefore[$macroName];
            }
        }

        return $directMacrosAfter;
    }

    /**
     * Passwords are hashed, as the legacy forms do, so that a password change is detected without exposing it.
     *
     * @param list<Macro> $macros
     *
     * @return array<string,string>
     */
    private function formatMacros(array $macros): array
    {
        $names = [];
        $values = [];
        $passwordPositions = [];
        foreach ($macros as $position => $macro) {
            $names[] = $macro->getName();
            if ($macro->isPassword()) {
                $values[] = md5($macro->getValue());
                $passwordPositions[] = $position;
            } else {
                $values[] = $macro->getValue();
            }
        }

        $details = [
            'macroInput' => implode(',', $names),
            'macroValue' => implode(',', $values),
        ];
        if ($passwordPositions !== []) {
            $details['refMacroPassword'] = implode(',', $passwordPositions);
        }

        return $details;
    }
}
