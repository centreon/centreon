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

namespace Tests\App\Monitoring\Application\Command;

use App\Monitoring\Application\Command\DeleteCommentCommand;
use App\Monitoring\Application\Command\DeleteCommentCommandHandler;
use App\Monitoring\Domain\Exception\CommentNotFoundException;
use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentEntryTypeEnum;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use PHPUnit\Framework\TestCase;
use Tests\App\Monitoring\Infrastructure\Double\EngineCommandSenderSpy;
use Tests\App\Monitoring\Infrastructure\Double\FakeCommentRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DeleteCommentCommandHandlerTest extends TestCase
{
    private FakeCommentRepository $commentRepository;

    private EngineCommandSenderSpy $engineCommandSender;

    private DeleteCommentCommandHandler $handler;

    protected function setUp(): void
    {
        $this->commentRepository = new FakeCommentRepository();
        $this->engineCommandSender = new EngineCommandSenderSpy();
        $this->handler = new DeleteCommentCommandHandler($this->commentRepository, $this->engineCommandSender);
    }

    public function testItAsksTheEngineToDeleteTheComment(): void
    {
        $comment = $this->comment(5);
        $this->commentRepository->add($comment);

        ($this->handler)(new DeleteCommentCommand(new CommentId(5), TestActingUsers::restricted(7)));

        self::assertSame([[$comment]], $this->engineCommandSender->deletedComments);
    }

    public function testItThrowsWhenTheCommentIsUnknownOrNoLongerActive(): void
    {
        $this->expectException(CommentNotFoundException::class);

        try {
            ($this->handler)(new DeleteCommentCommand(new CommentId(999), TestActingUsers::unrestricted()));
        } finally {
            self::assertSame([], $this->engineCommandSender->deletedComments);
        }
    }

    public function testItThrowsWhenTheCommentIsOutsideTheScopeOfARestrictedActor(): void
    {
        $this->commentRepository->add($this->comment(5), inRestrictedScope: false);

        $this->expectException(CommentNotFoundException::class);

        try {
            ($this->handler)(new DeleteCommentCommand(new CommentId(5), TestActingUsers::restricted(7)));
        } finally {
            self::assertSame([], $this->engineCommandSender->deletedComments);
        }
    }

    public function testAnUnrestrictedActorIsNotScopedByAcl(): void
    {
        $comment = $this->comment(5);
        $this->commentRepository->add($comment, inRestrictedScope: false);

        ($this->handler)(new DeleteCommentCommand(new CommentId(5), TestActingUsers::unrestricted(1)));

        self::assertSame([[$comment]], $this->engineCommandSender->deletedComments);
    }

    private function comment(int $id): Comment
    {
        return new Comment(
            id: new CommentId($id),
            internalId: 81,
            resource: new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1),
            author: 'admin',
            text: 'Disk replaced',
            entryTime: new \DateTimeImmutable('@1700000000'),
            persistent: true,
            entryType: CommentEntryTypeEnum::User,
        );
    }
}
