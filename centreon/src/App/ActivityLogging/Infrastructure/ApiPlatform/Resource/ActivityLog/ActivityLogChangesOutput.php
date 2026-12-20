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

namespace App\ActivityLogging\Infrastructure\ApiPlatform\Resource\ActivityLog;

use ApiPlatform\Metadata\ApiProperty;
use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog\ListActivityLogsProvider;

/**
 * What one activity log changed.
 */
final readonly class ActivityLogChangesOutput
{
    /**
     * @param list<ActivityLogFieldChangeOutput> $changes in the order the log recorded its fields
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public \DateTimeImmutable $date,
        #[ApiProperty(schema: ['type' => 'string', 'enum' => ListActivityLogsProvider::FILTERABLE_ACTIONS])]
        public ActionEnum $action,
        public ActivityLogChangesTargetOutput $target,
        public array $changes,
    ) {
    }
}
