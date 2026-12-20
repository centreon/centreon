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
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaUsageKindEnum;
use App\MonitoringConfiguration\Domain\Aggregate\MediaFolder\MediaFolder;
use App\MonitoringConfiguration\Domain\Repository\Criteria\MediaFolderCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalMediaFolderRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\MediaFolderTransformer;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Security\Infrastructure\Dbal\DbalAccessGroupRepository;
use App\Security\Infrastructure\Dbal\DbalResourceAccessRepository;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\Assert;

final class DbalMediaFolderRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalMediaFolderRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalMediaFolderRepository(
            $this->connection,
            new MediaFolderTransformer(),
            new AccessScopeResolver(new DbalResourceAccessRepository($this->connection, $this->connection, new DbalAccessGroupRepository($this->connection))),
        );
        $this->tag = bin2hex(random_bytes(5));
    }

    public function testFindAllListsTheFoldersByNameWithoutTheSystemOnesWhenAsked(): void
    {
        $this->insertFolder("b-{$this->tag}");
        $this->insertFolder("a-{$this->tag}", 'First');
        $systemId = $this->systemFolderId('centreon-map');

        $userFolders = $this->repository->findAll(MediaFolderCriteria::unscoped()->inUserFoldersOnly()->withSearch($this->tag));
        $all = $this->repository->findAll(MediaFolderCriteria::unscoped());

        self::assertSame(["a-{$this->tag}", "b-{$this->tag}"], $this->names($userFolders));
        self::assertSame('First', iterator_to_array($userFolders)[0]->comment);
        self::assertContains($systemId, array_map(static fn (MediaFolder $folder): int => $folder->id()->value, iterator_to_array($all)));
    }

    public function testFindAllRestrictsARestrictedActorToTheFoldersGranted(): void
    {
        $grantedId = $this->insertFolder("granted-{$this->tag}");
        $this->insertFolder("other-{$this->tag}");
        $actorId = $this->createActorGranted([$grantedId]);

        $folders = $this->repository->findAll(MediaFolderCriteria::forActor(TestActingUsers::restricted($actorId))->inUserFoldersOnly());

        self::assertSame(["granted-{$this->tag}"], $this->names($folders));
    }

    public function testFindAllPaginates(): void
    {
        foreach (['a', 'b', 'c'] as $prefix) {
            $this->insertFolder("{$prefix}-{$this->tag}");
        }

        $page = $this->repository->findAll(MediaFolderCriteria::unscoped()->withSearch($this->tag)->withPagination(new Pagination(2, 2)));

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(3, $page->getTotalItems());
        self::assertSame(["c-{$this->tag}"], $this->names($page));
    }

    public function testFindOneInUserFoldersRefusesAFolderNotGrantedOrSystem(): void
    {
        $grantedId = $this->insertFolder("granted-{$this->tag}");
        $otherId = $this->insertFolder("other-{$this->tag}");
        $systemId = $this->systemFolderId('ppm');
        $restricted = TestActingUsers::restricted($this->createActorGranted([$grantedId]));

        self::assertSame("granted-{$this->tag}", $this->repository->findOneInUserFolders(new MediaDirectoryId($grantedId), $restricted)?->name->value);
        self::assertNull($this->repository->findOneInUserFolders(new MediaDirectoryId($otherId), $restricted));
        self::assertNull($this->repository->findOneInUserFolders(new MediaDirectoryId($systemId), $restricted), 'A system folder is in every scope, never managed.');
        self::assertNull($this->repository->findOneInUserFolders(new MediaDirectoryId($systemId), TestActingUsers::unrestricted()));
        self::assertNull($this->repository->findOneInUserFolders(new MediaDirectoryId(2_100_000_000), TestActingUsers::unrestricted()));
    }

    public function testALegacyFolderKeepsItsDirectoryApartFromItsName(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "Brand-{$this->tag}", 'dir_alias' => "brand_dir-{$this->tag}"]);
        $folderId = (int) $this->connection->lastInsertId();

        $folder = $this->repository->findOneInUserFolders(new MediaDirectoryId($folderId), TestActingUsers::unrestricted());

        self::assertInstanceOf(MediaFolder::class, $folder);
        self::assertSame("Brand-{$this->tag}", $folder->name->value);
        self::assertSame("brand_dir-{$this->tag}", $folder->directory->value);
        self::assertSame($folderId, $this->repository->findOneByName(new MediaDirectory("brand_dir-{$this->tag}"))?->id()->value);
    }

    public function testAFolderWhoseDirectoryIsASystemOneIsNotManaged(): void
    {
        $this->connection->insert('view_img_dir', ['dir_name' => "Maps-{$this->tag}", 'dir_alias' => 'centreon-map']);
        $folderId = (int) $this->connection->lastInsertId();

        self::assertNull($this->repository->findOneInUserFolders(new MediaDirectoryId($folderId), TestActingUsers::unrestricted()));
    }

    public function testALegacyFolderOfAnInvalidDirectoryIsLeftOutAndAnInvalidNameGivesWayToTheDirectory(): void
    {
        $validId = $this->insertFolder("valid-{$this->tag}");
        $this->connection->insert('view_img_dir', ['dir_name' => "cisco.v2-{$this->tag}", 'dir_alias' => "cisco.v2-{$this->tag}"]);
        $this->connection->insert('view_img_dir', ['dir_name' => "my icons {$this->tag}", 'dir_alias' => "my_icons-{$this->tag}"]);

        $renamedId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir', ['dir_name' => "trailing-{$this->tag}\n", 'dir_alias' => "trailing-{$this->tag}\n"]);

        $folders = iterator_to_array($this->repository->findAll(MediaFolderCriteria::unscoped()->withSearch($this->tag)));

        self::assertSame(
            [$renamedId => "my_icons-{$this->tag}", $validId => "valid-{$this->tag}"],
            array_column(array_map(static fn (MediaFolder $folder): array => ['id' => $folder->id()->value, 'name' => $folder->name->value], $folders), 'name', 'id'),
        );
    }

    public function testExistsAnotherInDirectoryTellsAFolderSharingItsDirectory(): void
    {
        $firstId = $this->insertFolder("shared-{$this->tag}");
        $this->connection->insert('view_img_dir', ['dir_name' => "Shared_old-{$this->tag}", 'dir_alias' => "shared-{$this->tag}"]);
        $aloneId = $this->insertFolder("alone-{$this->tag}");
        $this->insertFolder("Alone-{$this->tag}x");

        self::assertTrue($this->repository->existsAnotherInDirectory(new MediaFolder(new MediaDirectoryId($firstId), new MediaDirectory("shared-{$this->tag}"))));
        self::assertFalse($this->repository->existsAnotherInDirectory(new MediaFolder(new MediaDirectoryId($aloneId), new MediaDirectory("alone-{$this->tag}"))));
    }

    public function testExistsByNameSeesTheLegacyFoldersThatCannotBeShown(): void
    {
        // a legacy row whose name is free but whose directory cannot be used: never shown, its name still taken
        $this->connection->insert('view_img_dir', ['dir_name' => "cisco-{$this->tag}", 'dir_alias' => "cisco.v2-{$this->tag}"]);

        self::assertNull($this->repository->findOneByName(new MediaDirectory("cisco-{$this->tag}")));
        self::assertTrue($this->repository->existsByName(new MediaDirectory("Cisco-{$this->tag}")));
        self::assertFalse($this->repository->existsByName(new MediaDirectory("juniper-{$this->tag}")));
    }

    public function testExistsByNameLeavesOutTheExceptedFolderOnly(): void
    {
        // a legacy folder shown under another name than its directory, and another folder named after that directory
        $this->connection->insert('view_img_dir', ['dir_name' => "Shown-{$this->tag}", 'dir_alias' => "icons-{$this->tag}"]);
        $legacyId = (int) $this->connection->lastInsertId();
        $otherId = $this->insertFolder("other-{$this->tag}");

        self::assertFalse($this->repository->existsByName(new MediaDirectory("icons-{$this->tag}"), except: new MediaDirectoryId($legacyId)));
        self::assertTrue($this->repository->existsByName(new MediaDirectory("other-{$this->tag}"), except: new MediaDirectoryId($legacyId)));
        self::assertTrue($this->repository->existsByName(new MediaDirectory("icons-{$this->tag}"), except: new MediaDirectoryId($otherId)));
    }

    public function testFindOneByNameComparesWithoutRegardToCase(): void
    {
        $folderId = $this->insertFolder("Logos-{$this->tag}");

        self::assertSame($folderId, $this->repository->findOneByName(new MediaDirectory("logos-{$this->tag}"))?->id()->value);
        self::assertNull($this->repository->findOneByName(new MediaDirectory("missing-{$this->tag}")));
    }

    public function testCountMediaAndFindUsagesSumTheImagesOfEachFolder(): void
    {
        $fullId = $this->insertFolder("full-{$this->tag}");
        $emptyId = $this->insertFolder("empty-{$this->tag}");
        $firstId = $this->insertMedia($fullId, 'first.png');
        $secondId = $this->insertMedia($fullId, 'second.png');
        $this->connection->insert('hostgroup', ['hg_name' => "hg1-{$this->tag}", 'hg_icon_image' => $firstId]);
        $this->connection->insert('hostgroup', ['hg_name' => "hg2-{$this->tag}", 'hg_icon_image' => $secondId]);
        $this->connection->insert('hostcategories', ['hc_name' => "hc-{$this->tag}", 'hc_alias' => 'c', 'icon_id' => $secondId]);

        $ids = new Collection([new MediaDirectoryId($fullId), new MediaDirectoryId($emptyId)], MediaDirectoryId::class);

        $counts = $this->repository->countMedia($ids);
        $usages = $this->repository->findUsages($ids)->toArray();

        self::assertSame([$fullId => 2, $emptyId => 0], $counts);
        self::assertSame(2, $usages[$fullId]->count(MediaUsageKindEnum::HostGroupIcon));
        self::assertSame(1, $usages[$fullId]->count(MediaUsageKindEnum::HostCategoryIcon));
        self::assertSame(3, $usages[$fullId]->total());
        self::assertSame(0, $usages[$emptyId]->total());
    }

    public function testFindUsagesCreditsAnImageLinkedToSeveralFoldersToEachOfThem(): void
    {
        $firstId = $this->insertFolder("first-{$this->tag}");
        $secondId = $this->insertFolder("second-{$this->tag}");
        $imageId = $this->insertMedia($firstId, 'shared.png');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $secondId, 'img_img_id' => $imageId]);
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}", 'hg_icon_image' => $imageId]);

        $usages = $this->repository->findUsages(new Collection([new MediaDirectoryId($firstId), new MediaDirectoryId($secondId)], MediaDirectoryId::class))->toArray();

        self::assertSame(1, $usages[$firstId]->total());
        self::assertSame(1, $usages[$secondId]->total());
    }

    public function testCountMediaCountsOnlyTheImagesTheListingShows(): void
    {
        $folderId = $this->insertFolder("counted-{$this->tag}");
        $this->insertMedia($folderId, 'shown.png');
        $this->insertMedia($folderId, ' spaced.png');
        $this->connection->insert('view_img', ['img_name' => 'blank', 'img_path' => ' ']);
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => (int) $this->connection->lastInsertId()]);

        self::assertSame([$folderId => 1], $this->repository->countMedia(new Collection([new MediaDirectoryId($folderId)], MediaDirectoryId::class)));
    }

    public function testFindAllSortsOnTheNameShownThenTheId(): void
    {
        // shown as "aa_icons-…": its name cannot be shown, its directory can
        $this->connection->insert('view_img_dir', ['dir_name' => "zz icons {$this->tag}", 'dir_alias' => "aa_icons-{$this->tag}"]);
        $legacyId = (int) $this->connection->lastInsertId();
        $plainId = $this->insertFolder("mm-{$this->tag}");

        $ids = array_map(
            static fn (MediaFolder $folder): int => $folder->id()->value,
            array_values(iterator_to_array($this->repository->findAll(MediaFolderCriteria::unscoped()->withSearch($this->tag)))),
        );

        self::assertSame([$legacyId, $plainId], $ids);
    }

    public function testAddWritesTheNameInBothColumnsAndAssignsTheId(): void
    {
        $folder = new MediaFolder(null, new MediaDirectory("added-{$this->tag}"), 'Added');

        $this->repository->add($folder);

        self::assertSame(
            ['dir_name' => "added-{$this->tag}", 'dir_alias' => "added-{$this->tag}", 'dir_comment' => 'Added'],
            $this->connection->fetchAssociative('SELECT dir_name, dir_alias, dir_comment FROM view_img_dir WHERE dir_id = ?', [$folder->id()->value]),
        );
    }

    public function testUpdateRenamesAndComments(): void
    {
        $folderId = $this->insertFolder("before-{$this->tag}", 'Before');
        $folder = new MediaFolder(new MediaDirectoryId($folderId), new MediaDirectory("before-{$this->tag}"), 'Before');
        $folder->rename(new MediaDirectory("after-{$this->tag}"));
        $folder->changeComment(null);

        $this->repository->update($folder);

        self::assertSame(
            ['dir_name' => "after-{$this->tag}", 'dir_alias' => "after-{$this->tag}", 'dir_comment' => null],
            $this->connection->fetchAssociative('SELECT dir_name, dir_alias, dir_comment FROM view_img_dir WHERE dir_id = ?', [$folderId]),
        );
    }

    public function testDeleteRemovesTheFolderWithItsImagesLinksAndAccessRules(): void
    {
        $folderId = $this->insertFolder("deleted-{$this->tag}");
        $keptFolderId = $this->insertFolder("kept-{$this->tag}");
        $imageId = $this->insertMedia($folderId, 'gone.png');
        $keptImageId = $this->insertMedia($keptFolderId, 'kept.png');
        $this->createActorGranted([$folderId]);

        $this->repository->delete(new MediaDirectoryId($folderId));

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM view_img_dir WHERE dir_id = ?', [$folderId]));
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM view_img WHERE img_id = ?', [$imageId]));
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM view_img_dir_relation WHERE dir_dir_parent_id = ?', [$folderId]));
        self::assertSame('0', $this->fetchString('SELECT COUNT(*) FROM acl_resources_image_folder_relations WHERE dir_id = ?', [$folderId]));
        self::assertSame('1', $this->fetchString('SELECT 1 FROM view_img WHERE img_id = ?', [$keptImageId]));
    }

    public function testDeletingAFolderKeepsAnImageLegacyAlsoLinkedToAnotherFolder(): void
    {
        $folderId = $this->insertFolder("deleted-{$this->tag}");
        $keptFolderId = $this->insertFolder("kept-{$this->tag}");
        $imageId = $this->insertMedia($folderId, 'shared.png');
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $keptFolderId, 'img_img_id' => $imageId]);

        $this->repository->delete(new MediaDirectoryId($folderId));

        self::assertSame('1', $this->fetchString('SELECT 1 FROM view_img WHERE img_id = ?', [$imageId]));
        self::assertSame((string) $keptFolderId, $this->fetchString('SELECT dir_dir_parent_id FROM view_img_dir_relation WHERE img_img_id = ?', [$imageId]));
    }

    /**
     * @param \IteratorAggregate<int, MediaFolder>&\Countable $folders
     *
     * @return list<string>
     */
    private function names(\IteratorAggregate&\Countable $folders): array
    {
        return array_values(array_map(static fn (MediaFolder $folder): string => $folder->name->value, iterator_to_array($folders)));
    }

    private function insertFolder(string $name, ?string $comment = null): int
    {
        $this->connection->insert('view_img_dir', ['dir_name' => $name, 'dir_alias' => $name, 'dir_comment' => $comment]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertMedia(int $folderId, string $filename): int
    {
        $this->connection->insert('view_img', ['img_name' => pathinfo($filename, \PATHINFO_FILENAME), 'img_path' => $filename]);
        $imageId = (int) $this->connection->lastInsertId();
        $this->connection->insert('view_img_dir_relation', ['dir_dir_parent_id' => $folderId, 'img_img_id' => $imageId]);

        return $imageId;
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

    private function systemFolderId(string $name): int
    {
        $dirId = $this->connection->fetchOne('SELECT dir_id FROM view_img_dir WHERE CAST(dir_name AS BINARY) = ?', [$name]);

        if ($dirId === false) {
            return $this->insertFolder($name);
        }
        Assert::integerish($dirId);

        return (int) $dirId;
    }

    /**
     * @param list<int> $folderIds
     */
    private function createActorGranted(array $folderIds): int
    {
        $alias = "actor-{$this->tag}-" . bin2hex(random_bytes(3));
        $this->connection->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_admin' => '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => "{$alias}@email.com",
        ]);
        $contactId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_groups', ['acl_group_name' => "group-{$alias}", 'acl_group_alias' => "group-{$alias}", 'acl_group_activate' => '1']);
        $groupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $groupId, 'contact_contact_id' => $contactId]);
        $this->connection->insert('acl_resources', ['acl_res_name' => "res-{$alias}", 'acl_res_alias' => "res-{$alias}", 'acl_res_activate' => '1', 'all_image_folders' => '0']);

        $resourceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => $groupId]);
        foreach ($folderIds as $folderId) {
            $this->connection->insert('acl_resources_image_folder_relations', ['acl_res_id' => $resourceId, 'dir_id' => $folderId]);
        }

        return $contactId;
    }
}
