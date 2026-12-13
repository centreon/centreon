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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\Dbal\CommentTransformer;
use App\Monitoring\Infrastructure\Dbal\DbalCommentRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type CommentRowTypeAlias from DbalCommentRepository
 */
final class CommentTransformerTest extends TestCase
{
    public function testAServiceIdOfZeroMakesAHostComment(): void
    {
        $comment = (new CommentTransformer())->transform($this->row([
            'service_id' => '0',
            // a host comment row joins no service: these are ignored even when set
            'service_description' => 'ping',
            'service_display_name' => 'Ping',
        ]));

        self::assertTrue($comment->isOnHost());
        self::assertEquals(new MonitoredResourceId(12), $comment->resource->id);
        self::assertNull($comment->resource->serviceDescription);
        self::assertNull($comment->resource->serviceDisplayName);
    }

    public function testItBuildsAServiceCommentFromTheRow(): void
    {
        $comment = (new CommentTransformer())->transform($this->row());

        self::assertSame(5, $comment->id()->value);
        self::assertSame(81, $comment->internalId);
        self::assertEquals(new MonitoredResourceId(12, 34), $comment->resource->id);
        self::assertSame('web-01', $comment->resource->hostName);
        self::assertSame('meta_3', $comment->resource->serviceDescription);
        self::assertSame('Total traffic', $comment->resource->serviceDisplayName);
        self::assertSame(2, $comment->resource->pollerId);
        self::assertSame('admin', $comment->author);
        self::assertSame('Disk replaced', $comment->text);
        self::assertSame(1700000000, $comment->entryTime->getTimestamp());
        self::assertTrue($comment->persistent);
        self::assertSame(CommentEntryTypeEnum::User, $comment->entryType);
    }

    public function testEmptyValuesAreReadAsUnset(): void
    {
        $comment = (new CommentTransformer())->transform($this->row(['author' => '', 'service_display_name' => '', 'data' => null]));

        self::assertNull($comment->author);
        self::assertNull($comment->resource->serviceDisplayName);
        self::assertNull($comment->text);
    }

    /**
     * @return iterable<string, array{int|string|null, bool}>
     */
    public static function providePersistentValues(): iterable
    {
        yield 'one' => ['1', true];

        yield 'zero' => ['0', false];

        yield 'unset' => [null, false];
    }

    #[DataProvider('providePersistentValues')]
    public function testOnlyAPersistentFlagOfOneMakesAPersistentComment(int|string|null $persistent, bool $expected): void
    {
        self::assertSame($expected, (new CommentTransformer())->transform($this->row(['persistent' => $persistent]))->persistent);
    }

    /**
     * @return iterable<string, array{int|string|null, CommentEntryTypeEnum|null}>
     */
    public static function provideEntryTypes(): iterable
    {
        yield 'user' => ['1', CommentEntryTypeEnum::User];

        yield 'downtime' => [2, CommentEntryTypeEnum::Downtime];

        yield 'flapping' => ['3', CommentEntryTypeEnum::Flapping];

        yield 'acknowledgement' => ['4', CommentEntryTypeEnum::Acknowledgement];

        yield 'unknown' => ['9', null];

        yield 'unset' => [null, null];
    }

    #[DataProvider('provideEntryTypes')]
    public function testTheBrokerEntryTypeIsMapped(int|string|null $entryType, ?CommentEntryTypeEnum $expected): void
    {
        self::assertSame($expected, (new CommentTransformer())->transform($this->row(['entry_type' => $entryType]))->entryType);
    }

    /**
     * @param array<string, int|string|null> $overrides
     *
     * @return CommentRowTypeAlias
     */
    private function row(array $overrides = []): array
    {
        // @phpstan-ignore return.type (the overrides only replace values of the row's own keys)
        return [
            'comment_id' => '5',
            'internal_id' => '81',
            'host_id' => '12',
            'service_id' => '34',
            'author' => 'admin',
            'data' => 'Disk replaced',
            'entry_time' => '1700000000',
            'persistent' => '1',
            'entry_type' => '1',
            'poller_id' => '2',
            'host_name' => 'web-01',
            'service_description' => 'meta_3',
            'service_display_name' => 'Total traffic',
            ...$overrides,
        ];
    }
}
