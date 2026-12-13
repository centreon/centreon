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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaFolderRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaFolderTransformer;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Webmozart\Assert\Assert;

/**
 * The locks the image writes rely on really hold a second session back. Both sessions are real connections,
 * outside the transaction every other test runs in: the rows are committed by the second session, since a row
 * the locking transaction inserted would block it anyway, and removed at the end of each test.
 */
final class MediaLockingTest extends KernelTestCase
{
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
    }

    protected function tearDown(): void
    {
        if ($this->locker->isTransactionActive()) {
            $this->locker->rollBack();
        }
        $this->locker->close();

        $this->otherSession->executeStatement(
            'DELETE rel, img FROM view_img_dir_relation rel INNER JOIN view_img img ON img.img_id = rel.img_img_id WHERE img.img_path LIKE ?',
            [self::TAG_PREFIX . '%'],
        );
        $this->otherSession->executeStatement('DELETE FROM view_img_dir WHERE dir_name LIKE ?', [self::TAG_PREFIX . '%']);
        $this->otherSession->close();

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

    private function committedFolder(): int
    {
        $this->otherSession->insert('view_img_dir', ['dir_name' => $this->tag, 'dir_alias' => $this->tag]);
        $folderId = $this->otherSession->lastInsertId();
        Assert::integerish($folderId);

        return (int) $folderId;
    }
}
