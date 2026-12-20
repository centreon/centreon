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

use App\MonitoringConfiguration\Domain\Aggregate\Media\Media;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaId;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsageKindEnum;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

final class DbalMediaRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalMediaRepository $repository;

    private string $tag;

    private int $defaultDirId;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        // The repository has no ApiPlatform consumer yet (that lands with the Provider), so the
        // container would prune it; construct it directly from the always-public DBAL connection.
        $this->repository = new DbalMediaRepository(
            $this->connection,
            new MediaTransformer(),
            new AccessScopeResolver(new DbalResourceAccessRepository($this->connection, $this->connection, new DbalAccessGroupRepository($this->connection))),
        );

        // unique per test run so assertions are isolated from any pre-seeded media
        $this->tag = Uuid::v4()->toRfc4122();
        $this->connection->insert('view_img_dir', ['dir_name' => "dir-{$this->tag}"]);
        $this->defaultDirId = (int) $this->connection->lastInsertId();
    }

    public function testExistsOneReturnsTrueForAnExistingMedia(): void
    {
        $imgId = $this->insertMedia("existing-{$this->tag}.png", $this->defaultDirId);

        self::assertTrue($this->repository->existsOne(new MediaId($imgId)));
    }

    public function testExistsOneReturnsFalseForAnUnknownMedia(): void
    {
        self::assertFalse($this->repository->existsOne(new MediaId(999999)));
    }

    public function testExistsOneReturnsFalseForAMediaWithNoDirectoryRelation(): void
    {
        $this->connection->insert('view_img', ['img_name' => "orphan-{$this->tag}.png", 'img_path' => "orphan-{$this->tag}.png"]);
        $imgId = (int) $this->connection->lastInsertId();

        self::assertFalse($this->repository->existsOne(new MediaId($imgId)));
    }

    public function testFindAllReturnsAllMediaWithoutAActor(): void
    {
        $name = "media-{$this->tag}.png";
        $this->insertMedia($name, $this->defaultDirId);

        $names = $this->names($this->repository->findAll(MediaCriteria::unscoped()));

        self::assertContains($name, $names);
    }

    public function testFindAllFiltersByNameUsingLike(): void
    {
        $this->insertMedia("match-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("other-{$this->tag}.png", $this->defaultDirId);

        $names = $this->names($this->repository->findAll(MediaCriteria::unscoped()->withName("match-{$this->tag}")));

        self::assertSame(["match-{$this->tag}.png"], $names);
    }

    public function testFindAllPaginatesAndReturnsATotalAcrossAllPages(): void
    {
        $this->insertMedia("pg-{$this->tag}-A.png", $this->defaultDirId);
        $this->insertMedia("pg-{$this->tag}-B.png", $this->defaultDirId);
        $this->insertMedia("pg-{$this->tag}-C.png", $this->defaultDirId);

        // scope to our own rows via the name filter so pre-seeded media cannot skew the total.
        // page 2 @ 1 item/page proves the OFFSET arithmetic (a page-1 request cannot).
        $result = $this->repository->findAll(
            MediaCriteria::unscoped()->withName("pg-{$this->tag}-")->withPagination(new Pagination(2, 1))
        );

        self::assertInstanceOf(Paginator::class, $result);
        self::assertSame(3, $result->getTotalItems());
        // rows are ordered by img_path (A, B, C), so page 2 is the second row
        self::assertSame(["pg-{$this->tag}-B.png"], $this->names($result));
    }

    public function testFindAllBuildsTheDirectoryFromTheJoinedFolder(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "custom-dir-{$this->tag}"]);
        $dirId = (int) $this->connection->lastInsertId();
        $this->insertMedia("with-dir-{$this->tag}.png", $dirId);

        /** @var list<Media> $medias */
        $medias = iterator_to_array($this->repository->findAll(MediaCriteria::unscoped()->withName("with-dir-{$this->tag}")));

        self::assertCount(1, $medias);
        self::assertSame("custom-dir-{$this->tag}", $medias[0]->directory->value);
    }

    public function testFindAllReturnsEveryMediaForAnUnrestrictedActor(): void
    {
        $accessibleName = "unrestricted-in-{$this->tag}";
        $this->insertMedia("{$accessibleName}.png", $this->defaultDirId);

        $actorId = $this->createActor();
        // one Access Group flagged all_image_folders='1': matches legacy's "sees everything" shortcut
        $this->linkContactToAclResourceForImageFolders($actorId, restrictToImageFolderIds: [], allImageFolders: true);

        $names = $this->names($this->repository->findAll(MediaCriteria::forActor(TestActingUsers::restricted($actorId))));

        self::assertContains("{$accessibleName}.png", $names);
    }

    public function testFindAllRestrictsToMediaInAnAccessibleFolder(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "restricted-dir-{$this->tag}"]);
        $restrictedDirId = (int) $this->connection->lastInsertId();

        $accessibleName = "folder-in-{$this->tag}.png";
        $this->insertMedia($accessibleName, $restrictedDirId);
        $inaccessibleName = "folder-out-{$this->tag}.png";
        $this->insertMedia($inaccessibleName, $this->defaultDirId);

        $actorId = $this->createActor();
        $this->linkContactToAclResourceForImageFolders($actorId, restrictToImageFolderIds: [$restrictedDirId], allImageFolders: false);

        $names = $this->names($this->repository->findAll(MediaCriteria::forActor(TestActingUsers::restricted($actorId))));

        self::assertContains($accessibleName, $names);
        self::assertNotContains($inaccessibleName, $names, 'Media in a folder not granted to the actor must be excluded.');
        self::assertContains($inaccessibleName, $this->names($this->repository->findAll(MediaCriteria::forActor(TestActingUsers::unrestricted($actorId)))), 'An unrestricted actor is not scoped by ACL.');
    }

    public function testFindAllReturnsNoMediaForARestrictedActorWithNoAccessGroup(): void
    {
        $this->insertMedia("anymedia-{$this->tag}.png", $this->defaultDirId);

        // an actor whose own contact record carries no ACL group relation at all
        $actorId = $this->createActor();

        $names = $this->names($this->repository->findAll(MediaCriteria::forActor(TestActingUsers::restricted($actorId))));

        self::assertSame([], $names, 'An actor with no active Access Group is restricted and sees no media.');
    }

    public function testFindAllReturnsAnEmptyPaginatorForARestrictedActorWithNoAccessGroup(): void
    {
        $this->insertMedia("anymedia-{$this->tag}.png", $this->defaultDirId);

        $actorId = $this->createActor();

        $result = $this->repository->findAll(
            MediaCriteria::forActor(TestActingUsers::restricted($actorId))->withPagination(new Pagination(1, 10))
        );

        self::assertInstanceOf(
            Paginator::class,
            $result,
            'Pagination metadata (totalItems, page, page size) must survive an empty ACL result, not degrade to a bare array.'
        );
        self::assertSame(0, $result->getTotalItems());
        self::assertSame(1, $result->getCurrentPage());
        self::assertSame(10, $result->getItemsPerPage());
        self::assertSame([], $this->names($result));
    }

    public function testFindOneInUserFoldersReturnsTheMediaWithItsFolderAndComment(): void
    {
        $imgId = $this->insertMedia("one-{$this->tag}.png", $this->defaultDirId, 'A comment');

        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Media::class, $media);
        self::assertSame("one-{$this->tag}.png", $media->name->value);
        self::assertSame($this->defaultDirId, $media->directoryId->value);
        self::assertSame("dir-{$this->tag}", $media->directory->value);
        self::assertSame('A comment', $media->comment);
    }

    public function testALegacyFolderGivesItsDirectoryToTheFileAndItsNameToTheFolder(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "Brand-{$this->tag}", 'dir_alias' => "brand_dir-{$this->tag}"]);
        $dirId = (int) $this->connection->lastInsertId();
        $imgId = $this->insertMedia("legacy-{$this->tag}.png", $dirId);

        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());

        self::assertInstanceOf(Media::class, $media);
        self::assertSame("brand_dir-{$this->tag}", $media->directory->value);
        self::assertSame("Brand-{$this->tag}", $media->folderName->value);
    }

    public function testTheImageManagementLeavesOutTheMediaOfALegacyFolderOfAnInvalidDirectoryOrOfAnUnusableName(): void
    {
        $legacy = $this->insertLegacyMedia();

        $names = $this->names($this->repository->findAll(MediaCriteria::unscoped()->withSearch($this->tag)->forImageManagement()));

        self::assertSame(["in-renamed-{$this->tag}.png", "in-valid-{$this->tag}.png"], $names);
        $renamed = $this->repository->findOneInUserFolders(new MediaId($legacy['renamed']), TestActingUsers::unrestricted());
        self::assertSame("my_icons-{$this->tag}", $renamed?->directory->value);
        self::assertSame("my_icons-{$this->tag}", $renamed->folderName->value);
        foreach (['dotted', 'spaced', 'blank'] as $hidden) {
            self::assertNull($this->repository->findOneInUserFolders(new MediaId($legacy[$hidden]), TestActingUsers::unrestricted()), "The {$hidden} media is left out.");
        }
    }

    public function testTheIconLookupsReturnEveryLinkedMediaFromTheDirectoryItIsServedFrom(): void
    {
        $legacy = $this->insertLegacyMedia();
        $expected = [
            $legacy['dotted'] => "cisco.v2-{$this->tag}/in-dotted-{$this->tag}.png",
            // the directory legacy serves the file from, not the name its folder is shown under
            $legacy['renamed'] => "my_icons-{$this->tag}/in-renamed-{$this->tag}.png",
            // trimmed, as these lookups always did
            $legacy['spaced'] => "dir-{$this->tag}/in-spaced-{$this->tag}.png",
            $legacy['valid'] => "dir-{$this->tag}/in-valid-{$this->tag}.png",
        ];
        $paths = static function (iterable $medias): array {
            $paths = [];
            foreach ($medias as $media) {
                Assert::isInstanceOf($media, Media::class);
                $paths[$media->id()->value] = $media->directory->value . '/' . $media->name->value;
            }
            ksort($paths);

            return $paths;
        };

        $byIds = $this->repository->findByIds(new Collection(array_map(static fn (int $id): MediaId => new MediaId($id), array_values($legacy)), MediaId::class));
        $all = $this->repository->findAll(MediaCriteria::unscoped()->withName($this->tag));
        $allForAnActor = $this->repository->findAll(MediaCriteria::forActor(TestActingUsers::unrestricted())->withName($this->tag));

        ksort($expected);
        self::assertSame($expected, $paths($byIds->toArray()), 'A blank name, which names no file, is the only one left out.');
        self::assertSame($expected, $paths($all));
        self::assertSame($expected, $paths($allForAnActor));
    }

    public function testAFolderWithoutAliasKeepsItsNameAsDirectory(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "noalias-{$this->tag}", 'dir_alias' => '']);
        $dirId = (int) $this->connection->lastInsertId();
        $imgId = $this->insertMedia("plain-{$this->tag}.png", $dirId);

        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());

        self::assertSame("noalias-{$this->tag}", $media?->directory->value);
    }

    public function testFindOneInUserFoldersHidesAMediaOfAFolderNotGranted(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "granted-{$this->tag}"]);
        $grantedDirId = (int) $this->connection->lastInsertId();
        $grantedId = $this->insertMedia("granted-{$this->tag}.png", $grantedDirId);
        $otherId = $this->insertMedia("other-{$this->tag}.png", $this->defaultDirId);
        $actorId = $this->createActor();
        $this->linkContactToAclResourceForImageFolders($actorId, restrictToImageFolderIds: [$grantedDirId], allImageFolders: false);
        $actor = TestActingUsers::restricted($actorId);

        self::assertInstanceOf(Media::class, $this->repository->findOneInUserFolders(new MediaId($grantedId), $actor));
        self::assertNull($this->repository->findOneInUserFolders(new MediaId($otherId), $actor), 'An id out of the actor folders must not be reachable.');
    }

    public function testAnImageLinkedToTwoFoldersIsFoundThroughTheOneGrantedWhateverTheLinkOrder(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "granted-{$this->tag}"]);
        $grantedDirId = (int) $this->connection->lastInsertId();
        $imgId = $this->insertMedia("shared-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $grantedDirId, 'img_img_id' => $imgId]);
        $actorId = $this->createActor();
        $this->linkContactToAclResourceForImageFolders($actorId, restrictToImageFolderIds: [$grantedDirId], allImageFolders: false);
        $actor = TestActingUsers::restricted($actorId);

        self::assertSame($grantedDirId, $this->repository->findOneInUserFolders(new MediaId($imgId), $actor)?->directoryId->value);
        self::assertSame($grantedDirId, $this->repository->findOneInUserFoldersForUpdate(new MediaId($imgId), $actor)?->directoryId->value);
        self::assertSame($this->defaultDirId, $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted())?->directoryId->value, 'The oldest link decides when both are reachable.');
    }

    public function testFindOneInUserFoldersHidesAMediaOfASystemFolderEvenFromAnUnrestrictedActor(): void
    {
        $systemDirId = $this->systemFolderId('ppm');
        $imgId = $this->insertMedia("pack-{$this->tag}.png", $systemDirId);

        self::assertNull($this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted()));
    }

    public function testFindOneInUserFoldersReturnsNullForAnUnknownMedia(): void
    {
        self::assertNull($this->repository->findOneInUserFolders(new MediaId(2_100_000_000), TestActingUsers::unrestricted()));
    }

    public function testFindOneByNameComparesTheFileNameWithRegardToCase(): void
    {
        $imgId = $this->insertMedia("Logo-{$this->tag}.png", $this->defaultDirId);
        $dirId = new MediaDirectoryId($this->defaultDirId);

        self::assertSame($imgId, $this->repository->findOneByName($dirId, new MediaName("Logo-{$this->tag}.png"))?->id()->value);
        self::assertNull($this->repository->findOneByName($dirId, new MediaName("logo-{$this->tag}.png")));
        self::assertNull($this->repository->findOneByName(new MediaDirectoryId(2_100_000_000), new MediaName("Logo-{$this->tag}.png")));
    }

    public function testFindUsagesCountsEachKindOfReference(): void
    {
        $usedId = $this->insertMedia("used-{$this->tag}.png", $this->defaultDirId);
        $unusedId = $this->insertMedia("unused-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}", 'hg_icon_image' => $usedId]);
        $this->connection->insert('hostcategories', ['hc_name' => "hc-{$this->tag}", 'hc_alias' => 'c', 'icon_id' => $usedId]);
        $this->connection->insert('hostcategories', ['hc_name' => "hs-{$this->tag}", 'hc_alias' => 's', 'level' => 1, 'icon_id' => $usedId]);
        $this->connection->insert('service_categories', ['sc_name' => "sc-{$this->tag}", 'sc_description' => 'c', 'icon_id' => $usedId]);
        $this->connection->insert('service_categories', ['sc_name' => "ss-{$this->tag}", 'sc_description' => 's', 'level' => 3, 'icon_id' => $usedId]);
        $this->connection->insert('service_categories', ['sc_name' => "ss2-{$this->tag}", 'sc_description' => 's', 'level' => 4, 'icon_id' => $usedId]);

        $usages = $this->repository->findUsages(new Collection([new MediaId($usedId), new MediaId($unusedId)], MediaId::class))->toArray();

        self::assertSame(1, $usages[$usedId]->count(MediaUsageKindEnum::HostGroupIcon));
        self::assertSame(1, $usages[$usedId]->count(MediaUsageKindEnum::HostCategoryIcon));
        self::assertSame(1, $usages[$usedId]->count(MediaUsageKindEnum::HostSeverityIcon));
        self::assertSame(1, $usages[$usedId]->count(MediaUsageKindEnum::ServiceCategoryIcon));
        self::assertSame(2, $usages[$usedId]->count(MediaUsageKindEnum::ServiceSeverityIcon));
        self::assertSame(0, $usages[$usedId]->count(MediaUsageKindEnum::HostIcon));
        self::assertSame(6, $usages[$usedId]->total());
        self::assertSame(0, $usages[$unusedId]->total());
    }

    public function testFindFolderIdsOfGivesEveryFolderOfTheImageAndIgnoresALinkWithoutFolder(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "second-{$this->tag}"]);
        $secondDirId = (int) $this->connection->lastInsertId();
        $imgId = $this->insertMedia("linked-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $secondDirId, 'img_img_id' => $imgId]);
        $this->connection->insert('view_img', ['img_name' => 'orphan', 'img_path' => "orphan-{$this->tag}.png"]);

        $orphanId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => null, 'img_img_id' => $orphanId]);

        $folderIds = static fn (Collection $ids): array => array_values(array_map(static function (object $id): int {
            self::assertInstanceOf(MediaDirectoryId::class, $id);

            return $id->value;
        }, $ids->toArray()));
        self::assertSame([$this->defaultDirId, $secondDirId], $folderIds($this->repository->findFolderIdsOf(new MediaId($imgId))));
        self::assertSame([], $folderIds($this->repository->findFolderIdsOf(new MediaId($orphanId))));
        self::assertSame([], $folderIds($this->repository->findFolderIdsOf(new MediaId(2_100_000_000))));
    }

    public function testRenamingOnlyTheCaseOfTheFileReplacesTheLegacyName(): void
    {
        $this->connection->insert('view_img', ['img_name' => 'Company logo', 'img_path' => "logo-{$this->tag}.png"]);
        $imgId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $this->defaultDirId, 'img_img_id' => $imgId]);
        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());
        self::assertInstanceOf(Media::class, $media);

        $media->changeComment('kept name');
        $this->repository->update($media, $media->directoryId);
        $keptName = $this->mediaRow($imgId)['img_name'] ?? null;
        $media->rename(new MediaName("Logo-{$this->tag}.png"));
        $this->repository->update($media, $media->directoryId);

        self::assertSame('Company logo', $keptName);
        self::assertSame(["Logo-{$this->tag}", "Logo-{$this->tag}.png"], [$this->mediaRow($imgId)['img_name'] ?? null, $this->mediaRow($imgId)['img_path'] ?? null]);
    }

    public function testFindUsagesOfNoMediaIsEmpty(): void
    {
        self::assertCount(0, $this->repository->findUsages(new Collection([], MediaId::class)));
    }

    public function testAddStoresTheMediaInItsFolderAndAssignsItsId(): void
    {
        $media = new Media(null, new MediaName("added-{$this->tag}.png"), new MediaDirectory("dir-{$this->tag}"), new MediaDirectoryId($this->defaultDirId), 'Added');

        $this->repository->add($media);

        self::assertSame(
            ['img_name' => "added-{$this->tag}", 'img_path' => "added-{$this->tag}.png", 'img_comment' => 'Added', 'dir_dir_parent_id' => $this->defaultDirId],
            $this->mediaRow($media->id()->value),
        );
    }

    public function testUpdateRenamesMovesAndCommentsTheMediaKeepingItsId(): void
    {
        $imgId = $this->insertMedia("before-{$this->tag}.png", $this->defaultDirId, 'Before');
        $this->connection->insert('view_img_dir', ['dir_name' => "target-{$this->tag}"]);
        $targetDirId = (int) $this->connection->lastInsertId();
        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());
        self::assertInstanceOf(Media::class, $media);

        $media->rename(new MediaName("after-{$this->tag}.png"));
        $media->moveTo(new MediaFolder(new MediaDirectoryId($targetDirId), new MediaDirectory("target-{$this->tag}")));
        $media->changeComment(null);

        $this->repository->update($media, new MediaDirectoryId($this->defaultDirId));

        self::assertSame(
            ['img_name' => "after-{$this->tag}", 'img_path' => "after-{$this->tag}.png", 'img_comment' => null, 'dir_dir_parent_id' => $targetDirId],
            $this->mediaRow($imgId),
        );
    }

    public function testDeleteRemovesTheMediaAndItsFolderLinkAndClearsTheHostIcons(): void
    {
        $imgId = $this->insertMedia("deleted-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('host', ['host_name' => "host-{$this->tag}", 'host_register' => '1']);
        $hostId = (int) $this->connection->lastInsertId();
        $this->connection->insert('extended_host_information', ['host_host_id' => $hostId, 'ehi_icon_image' => $imgId]);

        $this->repository->delete(new MediaId($imgId), new MediaDirectoryId($this->defaultDirId));

        self::assertNull($this->mediaRow($imgId));
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE img_img_id = ?', [$imgId]));
        self::assertNull($this->connection->fetchOne('SELECT ehi_icon_image FROM extended_host_information WHERE host_host_id = ?', [$hostId]));
    }

    public function testUpdateMovesOnlyTheLinkTheImageWasReadThroughAndACommentNoLink(): void
    {
        [$imgId, $otherDirId] = $this->insertImageLinkedToTwoFolders();
        $this->connection->insert('view_img_dir', ['dir_name' => "target-{$this->tag}"]);
        $targetDirId = (int) $this->connection->lastInsertId();
        $media = $this->repository->findOneInUserFolders(new MediaId($imgId), TestActingUsers::unrestricted());
        self::assertInstanceOf(Media::class, $media);

        $media->changeComment('Brand');
        $this->repository->update($media, $media->directoryId);
        self::assertSame([$this->defaultDirId, $otherDirId], $this->linkedFolderIds($imgId));

        $media->moveTo(new MediaFolder(new MediaDirectoryId($targetDirId), new MediaDirectory("target-{$this->tag}")));
        $this->repository->update($media, new MediaDirectoryId($this->defaultDirId));

        self::assertSame([$otherDirId, $targetDirId], $this->linkedFolderIds($imgId));
        self::assertSame('Brand', $this->mediaRow($imgId)['img_comment'] ?? null);
    }

    public function testDeleteRemovesTheLinkToTheFolderAndTheImageWithItsLastLink(): void
    {
        [$imgId, $otherDirId] = $this->insertImageLinkedToTwoFolders();

        $this->repository->delete(new MediaId($imgId), new MediaDirectoryId($this->defaultDirId));

        self::assertSame([$otherDirId], $this->linkedFolderIds($imgId));
        self::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM view_img WHERE img_id = ?', [$imgId]));

        $this->repository->delete(new MediaId($imgId), new MediaDirectoryId($otherDirId));

        self::assertSame([], $this->linkedFolderIds($imgId));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM view_img WHERE img_id = ?', [$imgId]));
    }

    public function testDeleteDanglingFolderLinksRemovesOnlyTheLinksToNothing(): void
    {
        $keptId = $this->insertMedia("kept-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $this->defaultDirId, 'img_img_id' => 2_100_000_000]);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => 2_100_000_000, 'img_img_id' => $keptId]);

        $removed = $this->repository->deleteDanglingFolderLinks();

        self::assertGreaterThanOrEqual(2, $removed);
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE img_img_id = 2100000000 OR dir_dir_parent_id = 2100000000'));
        self::assertSame($this->defaultDirId, $this->mediaRow($keptId)['dir_dir_parent_id'] ?? null);
    }

    public function testFindAllInUserFoldersOnlyLeavesOutTheSystemFolders(): void
    {
        $systemDirId = $this->systemFolderId('dashboards');
        $this->insertMedia("user-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("system-{$this->tag}.png", $systemDirId);

        $all = $this->names($this->repository->findAll(MediaCriteria::unscoped()->withName($this->tag)));
        $userOnly = $this->names($this->repository->findAll(MediaCriteria::unscoped()->withName($this->tag)->inUserFoldersOnly()));

        self::assertContains("system-{$this->tag}.png", $all, 'The existing listings keep the system folders.');
        self::assertSame(["user-{$this->tag}.png"], $userOnly);
    }

    public function testFindAllSearchesTheFileAndFolderNamesWithWildcardsTakenLiterally(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "pics-{$this->tag}"]);
        $picsDirId = (int) $this->connection->lastInsertId();
        $this->insertMedia("a_b-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("axb-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("in-pics-{$this->tag}.png", $picsDirId);

        self::assertSame(["a_b-{$this->tag}.png"], $this->names($this->repository->findAll(MediaCriteria::unscoped()->withSearch("a_b-{$this->tag}"))));
        self::assertSame(["in-pics-{$this->tag}.png"], $this->names($this->repository->findAll(MediaCriteria::unscoped()->withSearch("pics-{$this->tag}"))));
    }

    public function testFindAllFiltersByFolderAndSorts(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "other-{$this->tag}"]);
        $otherDirId = (int) $this->connection->lastInsertId();
        $this->insertMedia("b-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("a-{$this->tag}.png", $this->defaultDirId);
        $this->insertMedia("c-{$this->tag}.png", $otherDirId);

        $inFolder = $this->repository->findAll(MediaCriteria::unscoped()->withFolder(new MediaDirectoryId($this->defaultDirId))->withSort('name', SortDirectionEnum::DESC));
        $byFolder = $this->repository->findAll(MediaCriteria::unscoped()->withSearch($this->tag)->withSort('folder', SortDirectionEnum::DESC)->withSort('name', SortDirectionEnum::ASC));

        self::assertSame(["b-{$this->tag}.png", "a-{$this->tag}.png"], $this->names($inFolder));
        self::assertSame(["c-{$this->tag}.png", "a-{$this->tag}.png", "b-{$this->tag}.png"], $this->names($byFolder));
    }

    /**
     * @param \IteratorAggregate<int, Media>&\Countable $result
     *
     * @return list<string>
     */
    private function names(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (Media $media): string => $media->name->value,
            iterator_to_array($result)
        ));
    }

    private function insertMedia(string $name, int $dirId, ?string $comment = null): int
    {
        $this->connection->insert('view_img', ['img_name' => $name, 'img_path' => $name, 'img_comment' => $comment]);
        $imgId = (int) $this->connection->lastInsertId();

        $this->connection->insert('view_img_dir_relation', [
            'dir_dir_parent_id' => $dirId,
            'img_img_id' => $imgId,
        ]);

        return $imgId;
    }

    /**
     * Media as legacy let them be stored: in a folder named with a dot, in a folder whose name differs from its
     * directory, under a name with surrounding spaces, and under a blank name; beside a media of a valid name.
     *
     * @return array{dotted: int, renamed: int, spaced: int, valid: int, blank: int}
     */
    private function insertLegacyMedia(): array
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "cisco.v2-{$this->tag}", 'dir_alias' => "cisco.v2-{$this->tag}"]);
        $dottedDirId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir', ['dir_name' => "my icons {$this->tag}", 'dir_alias' => "my_icons-{$this->tag}"]);
        $renamedDirId = (int) $this->connection->lastInsertId();

        return [
            'dotted' => $this->insertMedia("in-dotted-{$this->tag}.png", $dottedDirId),
            'renamed' => $this->insertMedia("in-renamed-{$this->tag}.png", $renamedDirId),
            'spaced' => $this->insertMedia(" in-spaced-{$this->tag}.png ", $this->defaultDirId),
            'valid' => $this->insertMedia("in-valid-{$this->tag}.png", $this->defaultDirId),
            'blank' => $this->insertMedia('  ', $this->defaultDirId),
        ];
    }

    /**
     * @return array{img_name: string, img_path: string, img_comment: string|null, dir_dir_parent_id: int}|null
     */
    private function mediaRow(int $imgId): ?array
    {
        /** @var array{img_name: string, img_path: string, img_comment: string|null, dir_dir_parent_id: int|string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT img.img_name, img.img_path, img.img_comment, rel.dir_dir_parent_id
             FROM view_img img LEFT JOIN view_img_dir_relation rel ON rel.img_img_id = img.img_id WHERE img.img_id = ?',
            [$imgId],
        );
        if ($row === false) {
            return null;
        }
        $row['dir_dir_parent_id'] = (int) $row['dir_dir_parent_id'];

        return $row;
    }

    /**
     * @param list<mixed> $params
     */
    private function fetchString(string $sql, array $params = []): string
    {
        $value = $this->connection->fetchOne($sql, $params);
        Assert::nullOrScalar($value);

        return (string) $value;
    }

    /**
     * The id of a system folder, created when the database has none yet.
     */
    private function systemFolderId(string $name): int
    {
        $dirId = $this->connection->fetchOne('SELECT dir_id FROM view_img_dir WHERE CAST(dir_name AS BINARY) = ?', [$name]);
        if ($dirId !== false) {
            Assert::integerish($dirId);

            return (int) $dirId;
        }

        $this->connection->insert('view_img_dir', ['dir_name' => $name, 'dir_alias' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function createActor(): int
    {
        $this->connection->insert('contact', [
            'contact_name' => "actor-{$this->tag}-" . Uuid::v4()->toRfc4122(),
            'contact_alias' => "actor-{$this->tag}-" . Uuid::v4()->toRfc4122(),
            'contact_admin' => '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => Uuid::v4()->toRfc4122() . '@email.com',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<int> $restrictToImageFolderIds image folders explicitly granted through this
     *                                            resource's relations; irrelevant once $allImageFolders is true
     */
    private function linkContactToAclResourceForImageFolders(int $contactId, array $restrictToImageFolderIds, bool $allImageFolders): void
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'group-' . Uuid::v4()->toRfc4122(),
            'acl_group_alias' => 'group-' . Uuid::v4()->toRfc4122(),
            'acl_group_activate' => '1',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_group_contacts_relations', [
            'acl_group_id' => $aclGroupId,
            'contact_contact_id' => $contactId,
        ]);

        $this->connection->insert('acl_resources', [
            'acl_res_name' => 'resource-' . $aclGroupId,
            'acl_res_alias' => 'resource-' . $aclGroupId,
            'acl_res_activate' => '1',
            'all_image_folders' => $allImageFolders ? '1' : '0',
        ]);
        $aclResId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_res_group_relations', [
            'acl_res_id' => $aclResId,
            'acl_group_id' => $aclGroupId,
        ]);

        foreach ($restrictToImageFolderIds as $imageFolderId) {
            $this->connection->insert('acl_resources_image_folder_relations', [
                'acl_res_id' => $aclResId,
                'dir_id' => $imageFolderId,
            ]);
        }
    }

    /**
     * @return array{int, int} the image, linked to the default folder then to another one, and the other folder
     */
    private function insertImageLinkedToTwoFolders(): array
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "other-{$this->tag}"]);
        $otherDirId = (int) $this->connection->lastInsertId();
        $imgId = $this->insertMedia("shared-{$this->tag}.png", $this->defaultDirId);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $otherDirId, 'img_img_id' => $imgId]);

        return [$imgId, $otherDirId];
    }

    /**
     * @return list<int>
     */
    private function linkedFolderIds(int $imgId): array
    {
        /** @var list<int|string> $folderIds */
        $folderIds = $this->connection->fetchFirstColumn('SELECT dir_dir_parent_id FROM view_img_dir_relation WHERE img_img_id = ? ORDER BY dir_dir_parent_id', [$imgId]);

        $ids = array_map(intval(...), $folderIds);
        sort($ids);

        return $ids;
    }
}
