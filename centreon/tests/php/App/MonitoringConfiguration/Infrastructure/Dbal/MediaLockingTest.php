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

use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\CreateMediaFolderCommandHandler;
use App\MonitoringConfiguration\Application\Command\DeleteMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\DeleteMediaFolderCommandHandler;
use App\MonitoringConfiguration\Application\Command\UpdateMediaCommand;
use App\MonitoringConfiguration\Application\Command\UpdateMediaCommandHandler;
use App\MonitoringConfiguration\Application\Command\UpdateMediaFolderCommand;
use App\MonitoringConfiguration\Application\Command\UpdateMediaFolderCommandHandler;
use App\MonitoringConfiguration\Application\Service\MediaFolderLocks;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaFolderAlreadyExistsException;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaFolderRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaFolderTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaTransformer;
use App\MonitoringConfiguration\Infrastructure\FileSystem\MediaFileStorage;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\NoValue;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\MonitoringConfiguration\Infrastructure\TemporaryMediaRoot;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

/**
 * The locks the image writes rely on really hold a second session back. Both sessions are real connections,
 * outside the transaction every other test runs in: the rows are committed by the second session, since a row
 * the locking transaction inserted would block it anyway, and removed at the end of each test.
 */
final class MediaLockingTest extends KernelTestCase
{
    use TemporaryMediaRoot;
    private const TAG_PREFIX = 'locking-';

    private Connection $locker;

    private Connection $otherSession;

    private DbalMediaFolderRepository $folders;

    private DbalMediaRepository $media;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $setupConnection */
        $setupConnection = self::getContainer()->get('doctrine.dbal.test_setup_default_connection');
        $this->otherSession = DriverManager::getConnection($setupConnection->getParams());
        // fail fast instead of waiting the default 50 seconds
        $this->otherSession->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->locker = DriverManager::getConnection($setupConnection->getParams());

        $scopes = new AccessScopeResolver(new DbalResourceAccessRepository($this->locker, $this->locker, new DbalAccessGroupRepository($this->locker)));
        $this->folders = new DbalMediaFolderRepository($this->locker, new MediaFolderTransformer(), $scopes);
        $this->media = new DbalMediaRepository($this->locker, new MediaTransformer(), $scopes);
        $this->tag = self::TAG_PREFIX . bin2hex(random_bytes(5));
        $this->createMediaRoot();
    }

    protected function tearDown(): void
    {
        if ($this->locker->isTransactionActive()) {
            $this->locker->rollBack();
        }
        $this->locker->close();

        $this->otherSession->executeStatement(
            'DELETE rel, img FROM view_img_dir_relation rel INNER JOIN view_img img ON img.img_id = rel.img_img_id
             INNER JOIN view_img_dir dir ON dir.dir_id = rel.dir_dir_parent_id WHERE dir.dir_name LIKE ? OR img.img_path LIKE ?',
            [self::TAG_PREFIX . '%', self::TAG_PREFIX . '%'],
        );
        $this->otherSession->executeStatement('DELETE FROM view_img_dir WHERE dir_name LIKE ?', [self::TAG_PREFIX . '%']);
        $this->otherSession->close();
        $this->removeMediaRoot();

        parent::tearDown();
    }

    public function testWithoutALockTheSecondSessionGoesThrough(): void
    {
        $folderId = $this->committedFolder();
        $this->locker->beginTransaction();
        $this->folders->findOneByName(new MediaDirectory($this->tag));

        $lockedId = $this->otherSession->fetchOne('SELECT dir_id FROM view_img_dir WHERE dir_id = ? FOR UPDATE', [$folderId]);
        Assert::integerish($lockedId);
        self::assertSame($folderId, (int) $lockedId);
    }

    public function testAFolderLockHoldsBackASecondSession(): void
    {
        $folderId = $this->committedFolder();

        $this->locker->beginTransaction();
        $this->folders->lock(new MediaDirectoryId($folderId));

        $this->expectException(LockWaitTimeoutException::class);
        $this->otherSession->fetchOne('SELECT dir_id FROM view_img_dir WHERE dir_id = ? FOR UPDATE', [$folderId]);
    }

    public function testLockingEveryFolderHoldsBackTheCreationOfAFolder(): void
    {
        $this->committedFolder();

        $this->locker->beginTransaction();
        $this->folders->lockAll();

        $this->expectException(LockWaitTimeoutException::class);
        $this->otherSession->insert('view_img_dir', ['dir_name' => "{$this->tag}-new", 'dir_alias' => "{$this->tag}-new"]);
    }

    public function testANameLookupHoldsBackASecondSessionWritingTheSameFolderLinks(): void
    {
        $folderId = $this->committedFolder();
        $this->otherSession->insert('view_img', ['img_name' => $this->tag, 'img_path' => "{$this->tag}.png"]);
        $imageId = (int) $this->otherSession->lastInsertId();
        $this->otherSession->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => $imageId]);

        $this->locker->beginTransaction();
        self::assertNotNull($this->media->findOneByName(new MediaDirectoryId($folderId), new MediaName("{$this->tag}.png")));

        $this->expectException(LockWaitTimeoutException::class);
        $this->otherSession->executeStatement('UPDATE view_img_dir_relation SET dir_dir_parent_id = dir_dir_parent_id WHERE img_img_id = ?', [$imageId]);
    }

    public function testAMoveOutOfAFolderHoldsBackTheDeletionOfThatFolder(): void
    {
        $sourceId = $this->committedFolder('source');
        $targetId = $this->committedFolder('target');
        $imageId = $this->committedImage($sourceId, 'source', 'logo.png');
        $this->locker->beginTransaction();

        $this->mediaHandlers($this->locker)['update'](new UpdateMediaCommand(new MediaId($imageId), new NoValue(), new MediaDirectoryId($targetId), new NoValue(), TestActingUsers::unrestricted()));

        $this->expectException(LockWaitTimeoutException::class);
        $this->mediaHandlers($this->otherSession)['deleteFolder'](new DeleteMediaFolderCommand(new MediaDirectoryId($sourceId), TestActingUsers::unrestricted()));
    }

    public function testAFolderRenameHoldsBackAMoveOutOfThatFolder(): void
    {
        $sourceId = $this->committedFolder('source');
        $targetId = $this->committedFolder('target');
        $imageId = $this->committedImage($sourceId, 'source', 'logo.png');
        $this->locker->beginTransaction();

        $this->mediaHandlers($this->locker)['updateFolder'](new UpdateMediaFolderCommand(new MediaDirectoryId($sourceId), new MediaDirectory("{$this->tag}-renamed"), new NoValue(), TestActingUsers::unrestricted()));

        $this->expectException(LockWaitTimeoutException::class);
        $this->mediaHandlers($this->otherSession)['update'](new UpdateMediaCommand(new MediaId($imageId), new NoValue(), new MediaDirectoryId($targetId), new NoValue(), TestActingUsers::unrestricted()));
    }

    public function testAFolderCreationHoldsBackASecondCreationOfTheSameName(): void
    {
        $this->locker->beginTransaction();
        $this->mediaHandlers($this->locker)['createFolder'](new CreateMediaFolderCommand(new MediaDirectory("{$this->tag}-new"), null));

        $this->expectException(LockWaitTimeoutException::class);
        $this->mediaHandlers($this->otherSession)['createFolder'](new CreateMediaFolderCommand(new MediaDirectory("{$this->tag}-new"), null));
    }

    public function testACreationSeesAFolderCommittedAfterItsTransactionFirstRead(): void
    {
        $this->otherSession->beginTransaction();

        try {
            // a plain read: the snapshot the rest of the transaction would read from
            $this->otherSession->fetchOne('SELECT COUNT(*) FROM view_img_dir');
            $this->locker->beginTransaction();
            $this->mediaHandlers($this->locker)['createFolder'](new CreateMediaFolderCommand(new MediaDirectory("{$this->tag}-new"), null));
            $this->locker->commit();

            $this->expectException(MediaFolderAlreadyExistsException::class);
            $this->mediaHandlers($this->otherSession)['createFolder'](new CreateMediaFolderCommand(new MediaDirectory("{$this->tag}-new"), null));
        } finally {
            $this->otherSession->rollBack();
        }
    }

    public function testAFolderRenameHoldsBackTheRenameOfAnotherFolderToTheSameName(): void
    {
        $firstId = $this->committedFolder('first');
        $secondId = $this->committedFolder('second');
        $this->locker->beginTransaction();
        $this->mediaHandlers($this->locker)['updateFolder'](new UpdateMediaFolderCommand(new MediaDirectoryId($firstId), new MediaDirectory("{$this->tag}-same"), new NoValue(), TestActingUsers::unrestricted()));

        $this->expectException(LockWaitTimeoutException::class);
        $this->mediaHandlers($this->otherSession)['updateFolder'](new UpdateMediaFolderCommand(new MediaDirectoryId($secondId), new MediaDirectory("{$this->tag}-same"), new NoValue(), TestActingUsers::unrestricted()));
    }

    public function testReadingAFolderDoesNotWaitForItsLock(): void
    {
        $folderId = $this->committedFolder();
        $this->locker->beginTransaction();
        $this->folders->lockAll();

        $folder = $this->repositories($this->otherSession)['folders']->findOneInUserFolders(new MediaDirectoryId($folderId), TestActingUsers::unrestricted());

        self::assertSame($this->tag, $folder?->name->value);
    }

    public function testReadingAFolderForAnUpdateWaitsForItsLock(): void
    {
        $folderId = $this->committedFolder();
        $this->locker->beginTransaction();
        $this->folders->lockAll();

        $this->expectException(LockWaitTimeoutException::class);
        $this->repositories($this->otherSession)['folders']->findOneInUserFoldersForUpdate(new MediaDirectoryId($folderId), TestActingUsers::unrestricted());
    }

    public function testReadingAnImageDoesNotWaitForTheLockOfItsFolder(): void
    {
        $imageId = $this->committedImage($this->committedFolder('source'), 'source', 'logo.png');
        $this->locker->beginTransaction();
        $this->folders->lockAll();

        $media = $this->repositories($this->otherSession)['media']->findOneInUserFolders(new MediaId($imageId), TestActingUsers::unrestricted());

        self::assertSame('logo.png', $media?->name->value);
    }

    public function testReadingAnImageForAnUpdateWaitsForTheLockOfItsFolder(): void
    {
        $imageId = $this->committedImage($this->committedFolder('source'), 'source', 'logo.png');
        $this->locker->beginTransaction();
        $this->folders->lockAll();

        $this->expectException(LockWaitTimeoutException::class);
        $this->repositories($this->otherSession)['media']->findOneInUserFoldersForUpdate(new MediaId($imageId), TestActingUsers::unrestricted());
    }

    /**
     * @return array{folders: DbalMediaFolderRepository, media: DbalMediaRepository}
     */
    private function repositories(Connection $session): array
    {
        $scopes = new AccessScopeResolver(new DbalResourceAccessRepository($session, $session, new DbalAccessGroupRepository($session)));

        return [
            'folders' => new DbalMediaFolderRepository($session, new MediaFolderTransformer(), $scopes),
            'media' => new DbalMediaRepository($session, new MediaTransformer(), $scopes),
        ];
    }

    /**
     * The handlers writing through the given session, on the temporary media root.
     *
     * @return array{update: UpdateMediaCommandHandler, updateFolder: UpdateMediaFolderCommandHandler, deleteFolder: DeleteMediaFolderCommandHandler, createFolder: CreateMediaFolderCommandHandler}
     */
    private function mediaHandlers(Connection $session): array
    {
        ['folders' => $folders, 'media' => $media] = $this->repositories($session);
        $storage = new MediaFileStorage((string) $this->mediaRoot);

        return [
            'update' => new UpdateMediaCommandHandler($media, $folders, $storage, new MediaFolderLocks($media, $folders)),
            'updateFolder' => new UpdateMediaFolderCommandHandler($folders, $storage),
            'deleteFolder' => new DeleteMediaFolderCommandHandler($folders, $storage),
            'createFolder' => new CreateMediaFolderCommandHandler($folders, $storage),
        ];
    }

    private function committedFolder(string $suffix = ''): int
    {
        $name = $suffix === '' ? $this->tag : "{$this->tag}-{$suffix}";
        $this->otherSession->insert('view_img_dir', ['dir_name' => $name, 'dir_alias' => $name]);
        $folderId = $this->otherSession->lastInsertId();
        Assert::integerish($folderId);
        if ($this->mediaRoot !== null) {
            mkdir($this->mediaPath($name), 0o775, true);
        }

        return (int) $folderId;
    }

    private function committedImage(int $folderId, string $folderSuffix, string $filename): int
    {
        $this->otherSession->insert('view_img', ['img_name' => pathinfo($filename, \PATHINFO_FILENAME), 'img_path' => $filename]);
        $imageId = $this->otherSession->lastInsertId();
        Assert::integerish($imageId);
        $this->otherSession->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => (int) $imageId]);
        $this->writeMediaFile("{$this->tag}-{$folderSuffix}", $filename, 'png');

        return (int) $imageId;
    }
}
