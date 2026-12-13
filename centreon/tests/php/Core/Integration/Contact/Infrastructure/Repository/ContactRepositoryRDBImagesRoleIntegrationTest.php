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

namespace Tests\Core\Integration\Contact\Infrastructure\Repository;

use Centreon\Domain\Contact\Contact;
use Centreon\Domain\Contact\Interfaces\ContactRepositoryInterface;
use Tests\Core\Integration\CoreApiTestCase;

/**
 * The legacy contact loading builds the topology roles from the menu tree: Images, moved right under
 * Administration, gives ROLE_ADMINISTRATION_IMAGES_R[W], which the media API writes rely on.
 */
final class ContactRepositoryRDBImagesRoleIntegrationTest extends CoreApiTestCase
{
    // topology ids of Administration (page 5) and Administration > Images (page 511), www/install/insertTopology.sql
    private const IMAGES_TOPOLOGY_IDS = [5, 178];

    public function testTheImagesPageInReadAndWriteModeGivesTheReadAndWriteRole(): void
    {
        $contact = $this->contact('test-images-role-rw');

        self::assertTrue($contact->hasTopologyRole(Contact::ROLE_ADMINISTRATION_IMAGES_RW));
        self::assertFalse($contact->hasTopologyRole(Contact::ROLE_ADMINISTRATION_IMAGES_R));
        self::assertFalse($contact->hasTopologyRole('ROLE_ADMINISTRATION_PARAMETERS_IMAGES_RW'));
    }

    public function testTheImagesPageReadOnlyGivesTheReadRole(): void
    {
        $contact = $this->contact('test-images-role-r');

        self::assertTrue($contact->hasTopologyRole(Contact::ROLE_ADMINISTRATION_IMAGES_R));
        self::assertFalse($contact->hasTopologyRole(Contact::ROLE_ADMINISTRATION_IMAGES_RW));
    }

    protected static function apiUsers(): array
    {
        return [
            ['identifier' => 'test-images-role-rw', 'admin' => false, 'topologyPages' => self::imagesPages(accessRight: 1)],
            ['identifier' => 'test-images-role-r', 'admin' => false, 'topologyPages' => self::imagesPages(accessRight: 2)],
        ];
    }

    /**
     * @return array<array{id: int, access_right: int}>
     */
    private static function imagesPages(int $accessRight): array
    {
        return array_map(
            static fn (int $id): array => ['id' => $id, 'access_right' => $accessRight],
            self::IMAGES_TOPOLOGY_IDS,
        );
    }

    private function contact(string $alias): Contact
    {
        /** @var ContactRepositoryInterface $repository */
        $repository = self::getContainer()->get(ContactRepositoryInterface::class);
        $contact = $repository->findByName($alias);
        self::assertInstanceOf(Contact::class, $contact);

        return $contact;
    }
}
