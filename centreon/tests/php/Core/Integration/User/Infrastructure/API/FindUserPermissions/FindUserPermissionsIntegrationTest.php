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

namespace Tests\Core\Integration\User\Infrastructure\API\FindUserPermissions;

use Tests\Core\Integration\CoreApiTestCase;

/**
 * Route: GET /api/latest/users/acl/permissions
 */
final class FindUserPermissionsIntegrationTest extends CoreApiTestCase
{
    // topology ids of Configuration > Services > Service Groups (www/install/insertTopology.sql)
    private const SERVICE_GROUPS_TOPOLOGY_IDS = [6, 65, 75];

    // topology ids of Configuration > Hosts > Categories (www/install/insertTopology.sql)
    private const HOST_CATEGORIES_TOPOLOGY_IDS = [6, 64, 192];

    public function testTheReadWriteServiceGroupsPageGrantsTheServiceGroupWritePermission(): void
    {
        self::assertTrue($this->permissions('test-perm-sg-rw')['configuration_service_group_write'] ?? null);
    }

    public function testTheReadOnlyServiceGroupsPageDoesNotGrantIt(): void
    {
        self::assertArrayNotHasKey('configuration_service_group_write', $this->permissions('test-perm-sg-r'));
    }

    public function testTheReadWriteHostCategoriesPageGrantsTheHostCategoryWritePermission(): void
    {
        self::assertTrue($this->permissions('test-perm-hc-rw')['configuration_host_category_write'] ?? null);
    }

    public function testTheReadOnlyHostCategoriesPageDoesNotGrantIt(): void
    {
        self::assertArrayNotHasKey('configuration_host_category_write', $this->permissions('test-perm-hc-r'));
    }

    protected static function apiUsers(): array
    {
        return [
            ['identifier' => 'test-perm-sg-rw', 'admin' => false, 'topologyPages' => self::pages(self::SERVICE_GROUPS_TOPOLOGY_IDS, accessRight: 1)],
            ['identifier' => 'test-perm-sg-r', 'admin' => false, 'topologyPages' => self::pages(self::SERVICE_GROUPS_TOPOLOGY_IDS, accessRight: 2)],
            ['identifier' => 'test-perm-hc-rw', 'admin' => false, 'topologyPages' => self::pages(self::HOST_CATEGORIES_TOPOLOGY_IDS, accessRight: 1)],
            ['identifier' => 'test-perm-hc-r', 'admin' => false, 'topologyPages' => self::pages(self::HOST_CATEGORIES_TOPOLOGY_IDS, accessRight: 2)],
        ];
    }

    /**
     * @param list<int> $topologyIds
     *
     * @return array<array{id: int, access_right: int}>
     */
    private static function pages(array $topologyIds, int $accessRight): array
    {
        return array_map(
            static fn (int $id): array => ['id' => $id, 'access_right' => $accessRight],
            $topologyIds,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function permissions(string $login): array
    {
        $this->login($login);

        $response = $this->request('GET', '/api/latest/users/acl/permissions');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $body = json_decode((string) $response->getContent(), associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }
}
