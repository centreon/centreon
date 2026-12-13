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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Infrastructure\Dbal\MediaFolderTransformer;
use PHPUnit\Framework\TestCase;

final class MediaFolderTransformerTest extends TestCase
{
    public function testTransformMapsARowToTheAggregate(): void
    {
        $folder = (new MediaFolderTransformer())->transform(['id' => 3, 'name' => 'logos', 'comment' => 'Customer logos']);

        self::assertSame(3, $folder->id()->value);
        self::assertSame('logos', $folder->name->value);
        self::assertSame('Customer logos', $folder->comment);
    }

    public function testABlankCommentReadsAsNoComment(): void
    {
        // legacy stores an empty comment rather than NULL
        $folder = (new MediaFolderTransformer())->transform(['id' => 3, 'name' => 'logos', 'comment' => '']);

        self::assertNull($folder->comment);
    }
}
