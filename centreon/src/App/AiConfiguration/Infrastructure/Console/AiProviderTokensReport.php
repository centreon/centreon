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

/**
 * What moving the API tokens of the AI providers did, one line per provider whose token moved or
 * could not.
 */
final class AiProviderTokensReport
{
    /** @var list<AiProviderTokensReportLine> */
    public array $lines = [];

    public function moved(string $resource, int $tokens): void
    {
        $this->lines[] = new AiProviderTokensReportLine($resource, $tokens);
    }

    public function failed(string $resource, string $error): void
    {
        $this->lines[] = new AiProviderTokensReportLine($resource, 0, error: $error);
    }

    public function hasMoves(): bool
    {
        foreach ($this->lines as $line) {
            if ($line->error === null && $line->tokens > 0) {
                return true;
            }
        }

        return false;
    }

    public function hasFailures(): bool
    {
        foreach ($this->lines as $line) {
            if ($line->error !== null) {
                return true;
            }
        }

        return false;
    }
}
