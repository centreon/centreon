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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate;

use Webmozart\Assert\Assert;

/**
 * Free text, line breaks included. Bounds follow the `giv_graphs_template.comment` column, a TEXT counted in
 * bytes.
 */
final readonly class GraphTemplateComment
{
    public const MAX_LENGTH = 65535;

    public function __construct(
        public string $value,
    ) {
        Assert::stringNotEmpty(trim($value), 'The comment must not be blank.');
        Assert::lessThanEq(mb_strlen($value, '8bit'), self::MAX_LENGTH, 'The comment must not exceed %2$s bytes.');
    }
}
