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

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentHostOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentServiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\CommentResourceTransformer;
use PHPUnit\Framework\TestCase;

final class CommentResourceTransformerTest extends TestCase
{
    public function testAHostCommentHasNoService(): void
    {
        $entryTime = new \DateTimeImmutable('@1700000000');

        $resource = (new CommentResourceTransformer())->transform(new Comment(
            id: new CommentId(5),
            internalId: 81,
            resource: new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 2),
            author: 'admin',
            text: 'Disk replaced',
            entryTime: $entryTime,
            persistent: true,
            entryType: CommentEntryTypeEnum::Acknowledgement,
        ));

        self::assertSame(5, $resource->id);
        self::assertSame('host', $resource->resourceType);
        self::assertEquals(new CommentHostOutput(12, 'web-01'), $resource->host);
        self::assertNull($resource->service);
        self::assertSame('admin', $resource->author);
        self::assertSame('Disk replaced', $resource->text);
        self::assertSame($entryTime, $resource->entryTime);
        self::assertTrue($resource->persistent);
        self::assertSame('acknowledgement', $resource->entryType);
    }

    public function testAServiceIsNamedByItsDisplayName(): void
    {
        $resource = (new CommentResourceTransformer())->transform(
            $this->serviceComment(new MonitoredResource(new MonitoredResourceId(12, 34), '_Module_Meta', 'meta_3', 1, serviceDisplayName: 'Total traffic')),
        );

        self::assertSame('service', $resource->resourceType);
        self::assertEquals(new CommentHostOutput(12, '_Module_Meta'), $resource->host);
        self::assertEquals(new CommentServiceOutput(34, 'Total traffic', 'meta_3'), $resource->service);
    }

    public function testAServiceWithoutDisplayNameIsNamedByItsDescription(): void
    {
        $resource = (new CommentResourceTransformer())->transform(
            $this->serviceComment(new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', 1)),
        );

        self::assertEquals(new CommentServiceOutput(34, 'ping', 'ping'), $resource->service);
    }

    public function testUnsetValuesStayUnset(): void
    {
        $resource = (new CommentResourceTransformer())->transform(
            $this->serviceComment(new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', 1)),
        );

        self::assertNull($resource->author);
        self::assertNull($resource->text);
        self::assertFalse($resource->persistent);
        self::assertNull($resource->entryType);
    }

    private function serviceComment(MonitoredResource $resource): Comment
    {
        return new Comment(new CommentId(5), 81, $resource, null, null, new \DateTimeImmutable('@1700000000'), false, null);
    }
}
