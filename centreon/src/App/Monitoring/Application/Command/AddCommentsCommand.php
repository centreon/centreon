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

namespace App\Monitoring\Application\Command;

use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Application\Command\NonTransactionalCommand;

/**
 * Adds the same comment to each of the resources. Nothing is written to a database: the engines are asked to
 * add the comments.
 */
final readonly class AddCommentsCommand implements NonTransactionalCommand
{
    /**
     * @param non-empty-list<MonitoredResourceId> $resources
     * @param string $author the name the comments are signed with: the acting user's alias
     * @param ActingUser $actor whose ACL scope bounds the resources that may be commented
     */
    public function __construct(
        public array $resources,
        public string $text,
        public bool $persistent,
        public string $author,
        public ActingUser $actor,
    ) {
    }
}
