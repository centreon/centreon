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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Builds a comment from a row of the listing query. The broker stores a host comment with a service id of 0,
 * and numbers the kinds of entry from 1.
 *
 * @phpstan-import-type CommentRowTypeAlias from DbalCommentRepository
 *
 * @implements TransformerInterface<CommentRowTypeAlias, Comment>
 */
final readonly class CommentTransformer implements TransformerInterface
{
    private const ENTRY_TYPES = [
        1 => CommentEntryTypeEnum::User,
        2 => CommentEntryTypeEnum::Downtime,
        3 => CommentEntryTypeEnum::Flapping,
        4 => CommentEntryTypeEnum::Acknowledgement,
    ];

    /**
     * @param CommentRowTypeAlias $from
     */
    public function transform(mixed $from): Comment
    {
        $serviceId = (int) $from['service_id'];
        $isOnHost = $serviceId === 0;

        return new Comment(
            id: new CommentId((int) $from['comment_id']),
            internalId: (int) $from['internal_id'],
            resource: new MonitoredResource(
                id: new MonitoredResourceId((int) $from['host_id'], $isOnHost ? null : $serviceId),
                hostName: $from['host_name'],
                serviceDescription: $isOnHost ? null : (string) $from['service_description'],
                pollerId: (int) $from['poller_id'],
                serviceDisplayName: $isOnHost ? null : $this->nullIfEmpty($from['service_display_name']),
            ),
            author: $this->nullIfEmpty($from['author']),
            text: $from['data'],
            entryTime: new \DateTimeImmutable('@' . (int) $from['entry_time']),
            persistent: (int) $from['persistent'] === 1,
            entryType: $from['entry_type'] !== null ? (self::ENTRY_TYPES[(int) $from['entry_type']] ?? null) : null,
        );
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
