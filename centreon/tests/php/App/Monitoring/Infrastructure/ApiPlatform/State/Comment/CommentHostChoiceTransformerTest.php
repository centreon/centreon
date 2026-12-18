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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentHostChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\CommentHostChoiceTransformer;
use PHPUnit\Framework\TestCase;

final class CommentHostChoiceTransformerTest extends TestCase
{
    public function testAHostIsOfferedByItsIdAndItsName(): void
    {
        self::assertEquals(
            new CommentHostChoiceOutput(12, 'web-01'),
            (new CommentHostChoiceTransformer())->transform(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 3)),
        );
    }
}
