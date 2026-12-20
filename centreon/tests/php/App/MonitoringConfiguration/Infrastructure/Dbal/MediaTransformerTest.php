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

use App\MonitoringConfiguration\Infrastructure\Dbal\MediaTransformer;
use PHPUnit\Framework\TestCase;

final class MediaTransformerTest extends TestCase
{
    public function testTransformMapsARowToTheAggregate(): void
    {
        $media = (new MediaTransformer())->transform([
            'id' => 42,
            'name' => 'logo.png',
            'comment' => 'Company logo',
            'directory_id' => 7,
            'directory' => 'general',
        ]);

        self::assertSame(42, $media->id()->value);
        self::assertSame('logo.png', $media->name->value);
        self::assertSame('general', $media->directory->value);
        self::assertSame(7, $media->directoryId->value);
        self::assertSame('Company logo', $media->comment);
    }

    public function testTransformKeepsADirectoryAndANameLegacyStored(): void
    {
        $media = (new MediaTransformer())->transform([
            'id' => 43,
            'name' => ' router.png ',
            'comment' => null,
            'directory_id' => 8,
            'directory' => 'cisco.v2',
        ]);

        self::assertSame('cisco.v2', $media->directory->value);
        self::assertFalse($media->directory->isManageable());
        self::assertSame('cisco.v2', $media->folderName->value);
        // trimmed, as the icon lookups always did
        self::assertSame('router.png', $media->name->value);
    }
}
