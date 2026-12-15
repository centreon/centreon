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

namespace App\AiConfiguration\Domain\Exception;

use App\AiConfiguration\Domain\Aggregate\AiProvider\AiProviderId;

/**
 * A database write of an AI provider configuration failed. The driver exception is not chained: it can
 * quote the configuration, which holds the plain API token when the vault is off.
 */
final class AiProviderWriteFailedException extends \RuntimeException
{
    public static function forCreation(): self
    {
        return new self('The AI provider configuration was not created: the database write failed.');
    }

    public static function forUpdate(AiProviderId $aiProviderId): self
    {
        return new self(sprintf('AI provider configuration %d was not updated: the database write failed.', $aiProviderId->value));
    }
}
