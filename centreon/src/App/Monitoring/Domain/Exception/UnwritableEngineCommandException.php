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

namespace App\Monitoring\Domain\Exception;

/**
 * An engine command cannot be written on one line: one of its fields holds a control character, which would end
 * the line early. Nothing was sent.
 */
final class UnwritableEngineCommandException extends \RuntimeException
{
    public static function author(): self
    {
        return new self('The comments cannot be signed with your alias: it holds a control character. Nothing was sent.');
    }

    public static function command(): self
    {
        return new self('The command cannot be written on one line: it holds a control character. Nothing was sent.');
    }
}
