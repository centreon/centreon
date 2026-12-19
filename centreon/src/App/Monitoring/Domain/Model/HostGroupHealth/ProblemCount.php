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

namespace App\Monitoring\Domain\Model\HostGroupHealth;

use Webmozart\Assert\Assert;

/**
 * How many services of a host are in one problem status, split by whether the problem is handled: acknowledged
 * or in a downtime.
 */
final readonly class ProblemCount
{
    public function __construct(
        public int $unhandled,
        public int $handled,
    ) {
        Assert::natural($unhandled);
        Assert::natural($handled);
    }

    public static function none(): self
    {
        return new self(unhandled: 0, handled: 0);
    }

    public function total(): int
    {
        return $this->unhandled + $this->handled;
    }
}
