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

namespace App\Shared\Application\Command;

/**
 * A command result carrying a failure that command.bus throws once the transaction is committed, so the
 * handler keeps its writes (a billed LLM usage row) although the command fails. Only command.bus throws it:
 * a query.bus handler returning one would silently succeed.
 *
 * - The handler must queue no after-commit event: the throw discards the events queued by that dispatch.
 * - In a nested dispatch the commit is only a savepoint that the outer transaction can still roll back.
 */
interface FailsAfterCommitResultInterface
{
    public function failure(): ?\Throwable;
}
