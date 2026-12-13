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

namespace Tests\App\Monitoring\Domain\Model\Comment;

use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CommentTest extends TestCase
{
    public function testItKeepsWhatTheBrokerStored(): void
    {
        $resource = new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 2);
        $entryTime = new \DateTimeImmutable('@1700000000');

        $comment = new Comment(
            id: new CommentId(5),
            internalId: 81,
            resource: $resource,
            author: 'admin',
            text: 'Disk replaced',
            entryTime: $entryTime,
            persistent: true,
            entryType: CommentEntryTypeEnum::User,
        );

        self::assertSame(5, $comment->id()->value);
        self::assertSame(81, $comment->internalId);
        self::assertSame($resource, $comment->resource);
        self::assertSame('admin', $comment->author);
        self::assertSame('Disk replaced', $comment->text);
        self::assertSame($entryTime, $comment->entryTime);
        self::assertTrue($comment->persistent);
        self::assertSame(CommentEntryTypeEnum::User, $comment->entryType);
    }

    public function testItTellsWhetherItIsOnAHost(): void
    {
        self::assertTrue($this->comment(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, 1))->isOnHost());
        self::assertFalse($this->comment(new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', 1))->isOnHost());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideInvalidInternalIds(): iterable
    {
        yield 'zero' => [0];

        yield 'negative' => [-1];
    }

    #[DataProvider('provideInvalidInternalIds')]
    public function testItRejectsAnEngineIdThatIsNotPositive(int $internalId): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->comment(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, 1), $internalId);
    }

    private function comment(MonitoredResource $resource, int $internalId = 1): Comment
    {
        return new Comment(new CommentId(1), $internalId, $resource, null, null, new \DateTimeImmutable(), false, null);
    }
}
