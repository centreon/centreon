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

namespace App\MonitoringConfiguration\Domain\Aggregate\Media;

use App\Shared\Domain\Aggregate\AggregateRoot;
use Webmozart\Assert\Assert;

/**
 * A folder of images, stored as a directory of the media root named after it.
 *
 * @extends AggregateRoot<MediaDirectoryId>
 */
final class MediaFolder extends AggregateRoot
{
    public const COMMENT_MAX_LENGTH = Media::COMMENT_MAX_LENGTH;

    public ?string $comment;

    public function __construct(
        ?MediaDirectoryId $id,
        public MediaDirectory $name,
        ?string $comment = null,
    ) {
        parent::__construct($id);
        $this->comment = $this->normalizeComment($comment);
    }

    public function rename(MediaDirectory $name): void
    {
        $this->name = $name;
    }

    public function changeComment(?string $comment): void
    {
        $this->comment = $this->normalizeComment($comment);
    }

    public function isSystem(): bool
    {
        return $this->name->isSystem();
    }

    /**
     * A blank comment is no comment.
     */
    private function normalizeComment(?string $comment): ?string
    {
        if ($comment === null || trim($comment) === '') {
            return null;
        }

        Assert::maxLength($comment, self::COMMENT_MAX_LENGTH);

        return $comment;
    }
}
