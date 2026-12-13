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

namespace Tests\www\class\CentreonClapi;

use Centreon_Object_Acl_Menu;
use CentreonClapi\CentreonACLMenu;
use CentreonDB;
use CentreonDBStatement;
use PHPUnit\Framework\TestCase;

/**
 * The menus moved elsewhere in the tree keep being granted under their former path, which module ACL menu files
 * still name. The database is replaced by a mock: CLAPI type-hints the concrete CentreonDB, no fake can stand in.
 */
final class CentreonACLMenuTest extends TestCase
{
    private const ACL_MENU_ID = 7;

    /** @var list<int> the topology ids granted, in order */
    private array $granted = [];

    /** @var list<int> the topology ids revoked, in order */
    private array $revoked = [];

    public function testTheFormerPathOfTheImagesMenuResolvesToItsNewPath(): void
    {
        self::assertSame(['Administration', 'Images'], CentreonACLMenu::resolveMovedMenuPath(['Administration', 'Parameters', 'Images']));
        self::assertSame(['Administration', 'Images', ''], CentreonACLMenu::resolveMovedMenuPath(['Administration', 'Parameters', 'Images', '']));
        self::assertSame(['Administration', 'Images'], CentreonACLMenu::resolveMovedMenuPath(['administration', 'PARAMETERS', 'images']));
    }

    public function testOtherPathsAreLeftAsTheyAre(): void
    {
        self::assertSame(['Administration', 'Parameters', 'Centreon UI'], CentreonACLMenu::resolveMovedMenuPath(['Administration', 'Parameters', 'Centreon UI']));
        self::assertSame(['Administration', 'Parameters'], CentreonACLMenu::resolveMovedMenuPath(['Administration', 'Parameters']));
        self::assertSame(['Administration', 'Images'], CentreonACLMenu::resolveMovedMenuPath(['Administration', 'Images']));
    }

    public function testGrantingTheFormerPathGrantsTheSameMenusAsTheNewOne(): void
    {
        $this->aclMenu()->grantRw('access;0;Administration;Parameters;Images;');
        $formerPath = $this->granted;

        $this->granted = [];
        $this->aclMenu()->grantRw('access;0;Administration;Images;');

        self::assertSame([50, 178], $formerPath);
        self::assertSame($formerPath, $this->granted);
    }

    public function testGrantingReadOnlyUsesTheNewPathToo(): void
    {
        $this->aclMenu()->grantRo('access;0;Administration;Parameters;Images');

        self::assertSame([50, 178], $this->granted);
    }

    /**
     * Revoking acts with the children flag set, as for any menu.
     */
    public function testRevokingTheFormerPathRevokesTheImagesMenu(): void
    {
        $this->aclMenu()->revoke('access;1;Administration;Parameters;Images;');
        $formerPath = $this->revoked;

        $this->revoked = [];
        $this->aclMenu()->revoke('access;1;Administration;Images;');

        self::assertSame([178], $formerPath);
        self::assertSame($formerPath, $this->revoked);
    }

    private function aclMenu(): CentreonACLMenu
    {
        $aclMenu = (new \ReflectionClass(CentreonACLMenu::class))->newInstanceWithoutConstructor();

        $object = $this->createMock(Centreon_Object_Acl_Menu::class);
        $object->method('getUniqueLabelField')->willReturn('acl_topo_name');
        $object->method('getIdByParameter')->willReturn([self::ACL_MENU_ID]);

        $db = $this->createMock(CentreonDB::class);
        $db->method('query')->willReturnCallback(fn (string $query, mixed $parameters = null): CentreonDBStatement => $this->answer($query, (array) $parameters));

        $reflection = new \ReflectionClass(CentreonACLMenu::class);
        $reflection->getProperty('object')->setValue($aclMenu, $object);
        $reflection->getProperty('db')->setValue($aclMenu, $db);

        return $aclMenu;
    }

    /**
     * The topology of a platform where Images sits right under Administration, Parameters still existing.
     *
     * @param array<int, mixed> $parameters
     */
    private function answer(string $query, array $parameters): CentreonDBStatement
    {
        $topology = [
            // [topology_id, topology_name, topology_page, topology_parent]
            [50, 'Administration', 5, null],
            [98, 'Parameters', 501, 5],
            [178, 'Images', 511, 5],
        ];

        $row = false;
        if (str_starts_with($query, 'INSERT INTO acl_topology_relations')) {
            $this->granted[] = (int) $parameters[1];
        } elseif (str_starts_with($query, 'DELETE FROM acl_topology_relations')) {
            $this->revoked[] = (int) $parameters[1];
        } elseif (str_contains($query, 'topology_parent IS NULL')) {
            $row = $this->find($topology, (string) $parameters[0], null);
        } elseif (str_contains($query, 'topology_parent = ?') && isset($parameters[2])) {
            $row = $this->find($topology, (string) $parameters[0], (int) $parameters[2]);
        }

        $statement = $this->createMock(CentreonDBStatement::class);
        $statement->method('fetch')->willReturn($row);

        return $statement;
    }

    /**
     * @param list<array{int, string, int, ?int}> $topology
     *
     * @return array{topology_id: int, topology_page: int}|false
     */
    private function find(array $topology, string $name, ?int $parent): array|false
    {
        foreach ($topology as [$id, $topologyName, $page, $topologyParent]) {
            if (mb_strtolower($topologyName) === mb_strtolower($name) && $topologyParent === $parent) {
                return ['topology_id' => $id, 'topology_page' => $page];
            }
        }

        return false;
    }
}
