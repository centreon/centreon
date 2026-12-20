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

namespace App\Security\Infrastructure\ApiPlatform\Resource\Session;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\NotExposed;
use ApiPlatform\Metadata\Post;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\State\Session\CloseUserSessionsProcessor;
use App\Security\Infrastructure\ApiPlatform\State\Session\ListSessionsProvider;
use App\Security\Infrastructure\ApiPlatform\State\Session\RequestLdapSynchronizationProcessor;

/**
 * The Administration > Sessions page of the web interface. Its operations serve that page only: they stay out of
 * the API documentation, and their voters refuse a request authenticated by an API token.
 */
#[ApiResource(
    shortName: 'Session',
    operations: [
        // Every session at once, by user name: the page shows them all on one page.
        new GetCollection(
            uriTemplate: '/administration/sessions',
            openapi: false,
            paginationEnabled: false,
            // a null property is sent as null rather than dropped: every session has the same keys, even when a value
            // is unknown or withheld
            normalizationContext: ['skip_null_values' => false],
            provider: ListSessionsProvider::class,
            security: '
                is_granted("' . SessionPermissionEnum::CanRead->value . '") or
                is_granted("' . SessionPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to list the sessions',
        ),
        // gives each listed session its IRI; the route itself answers 404
        new NotExposed(
            uriTemplate: '/administration/sessions/{id}',
            requirements: ['id' => '\d+'],
        ),
        new Delete(
            uriTemplate: '/administration/sessions/users/{userId}',
            requirements: ['userId' => '[1-9]\d*'],
            uriVariables: ['userId'],
            openapi: false,
            status: 204,
            read: false,
            output: false,
            processor: CloseUserSessionsProcessor::class,
            security: 'is_granted("' . SessionActionEnum::CloseUserSessions->value . '")',
            securityMessage: 'You are not allowed to disconnect this user',
        ),
        // Ends every session of an LDAP user, so that their next login reads their data from the directory again.
        new Post(
            uriTemplate: '/administration/sessions/users/{userId}/ldap_synchronization',
            requirements: ['userId' => '[1-9]\d*'],
            uriVariables: ['userId'],
            openapi: false,
            status: 204,
            read: false,
            deserialize: false,
            validate: false,
            input: false,
            output: false,
            processor: RequestLdapSynchronizationProcessor::class,
            security: 'is_granted("' . SessionActionEnum::RequestLdapSynchronization->value . '")',
            securityMessage: 'You are not allowed to request an LDAP synchronization',
        ),
    ],
)]
final readonly class SessionResource
{
    /**
     * @param int $id the session row, never the session id: that one is a credential
     * @param ?string $ipAddress the address of the browser's last contact, a legacy page load or a keep-alive; null
     *                           when unknown, or to a viewer who is not a Centreon administrator
     * @param ?SessionPositionOutput $position the menu page the browser was last on; null when unknown, or to a viewer
     *                                         who is not a Centreon administrator
     * @param ?\DateTimeImmutable $lastRequest when the browser last contacted the server: a legacy page load or a
     *                                         keep-alive
     * @param ?SessionLdapOutput $ldap present for an LDAP user, to the users who may request a synchronization
     * @param ?SessionActionsOutput $actions null to a user who may take no action
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        #[ApiProperty(genId: false)]
        public SessionUserOutput $user,
        public ?string $ipAddress,
        #[ApiProperty(genId: false)]
        public ?SessionPositionOutput $position,
        public ?\DateTimeImmutable $lastRequest,
        #[ApiProperty(genId: false)]
        public ?SessionLdapOutput $ldap,
        #[ApiProperty(genId: false)]
        public ?SessionActionsOutput $actions,
    ) {
    }
}
