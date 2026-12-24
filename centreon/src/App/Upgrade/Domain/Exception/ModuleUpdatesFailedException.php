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

namespace App\Upgrade\Domain\Exception;

use App\Shared\Domain\Collection;
use App\Upgrade\Domain\Model\ModuleUpdateFailure;

/**
 * Some modules could not be updated, after all of them were attempted.
 */
final class ModuleUpdatesFailedException extends \RuntimeException
{
    /**
     * @param Collection<ModuleUpdateFailure> $failures
     */
    public function __construct(public readonly Collection $failures, ?\Throwable $previous = null)
    {
        $messages = [];
        foreach ($failures as $failure) {
            $messages[] = sprintf('%s: %s', $failure->module, $failure->reason);
        }

        parent::__construct('Some module updates failed. ' . implode(' ', $messages), 0, $previous);
    }
}
