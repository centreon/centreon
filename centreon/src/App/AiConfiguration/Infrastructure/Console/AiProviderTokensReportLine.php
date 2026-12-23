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

final readonly class AiProviderTokensReportLine
{
    /**
     * @param string $resource the provider, by id and name, such as 'AI provider 3 "Anthropic"'
     * @param int $tokens how many moved
     * @param string|null $error why none moved
     */
    public function __construct(
        public string $resource,
        public int $tokens,
        public ?string $error = null,
    ) {
    }
}
