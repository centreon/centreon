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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\Session;

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Model\Session\SessionPosition;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Infrastructure\ApiPlatform\State\Session\SessionResourceTransformer;
use PHPUnit\Framework\TestCase;

final class SessionResourceTransformerTest extends TestCase
{
    public function testItLinksALegacyPageWithItsOptions(): void
    {
        $resource = (new SessionResourceTransformer())->transform([
            'session' => $this->session(new SessionPosition(page: 60301, name: 'Contacts / Users', urlOptions: '&o=c', reactUrl: null)),
            'withConnectionDetails' => true,
            'withLdap' => false,
            'actions' => null,
        ]);

        self::assertSame('Contacts / Users', $resource->position?->name);
        self::assertSame('/main.php?p=60301&o=c', $resource->position->url);
    }

    public function testItLinksALegacyPageWithoutOptions(): void
    {
        $resource = (new SessionResourceTransformer())->transform([
            'session' => $this->session(new SessionPosition(page: 504, name: 'Sessions', urlOptions: null, reactUrl: null)),
            'withConnectionDetails' => true,
            'withLdap' => false,
            'actions' => null,
        ]);

        self::assertSame('/main.php?p=504', $resource->position?->url);
    }

    public function testItLinksAReactPageToItsRoute(): void
    {
        $resource = (new SessionResourceTransformer())->transform([
            'session' => $this->session(new SessionPosition(page: 200, name: 'Resources Status', urlOptions: '&o=x', reactUrl: '/monitoring/resources')),
            'withConnectionDetails' => true,
            'withLdap' => false,
            'actions' => null,
        ]);

        self::assertSame('/monitoring/resources', $resource->position?->url);
    }

    public function testItCopiesTheSessionAndItsUser(): void
    {
        $session = $this->session(null, isLdap: true);

        $resource = (new SessionResourceTransformer())->transform(['session' => $session, 'withConnectionDetails' => true, 'withLdap' => false, 'actions' => null]);

        self::assertSame(7, $resource->id);
        self::assertSame(3, $resource->user->id);
        self::assertSame('jane', $resource->user->name);
        self::assertTrue($resource->user->isAdmin);
        self::assertFalse($resource->user->isCloudAdmin);
        self::assertFalse($resource->user->isEnabled);
        self::assertSame('192.0.2.7', $resource->ipAddress);
        self::assertSame($session->lastRequest, $resource->lastRequest);
        self::assertNull($resource->position);
        self::assertNull($resource->ldap);
        self::assertNull($resource->actions);
    }

    public function testItTellsACloudAdministrator(): void
    {
        $session = $this->session(null, isAdmin: false, isCloudAdmin: true);

        $resource = (new SessionResourceTransformer())->transform(['session' => $session, 'withConnectionDetails' => false, 'withLdap' => false, 'actions' => null]);

        self::assertFalse($resource->user->isAdmin);
        self::assertTrue($resource->user->isCloudAdmin);
    }

    public function testItWithholdsTheAddressAndThePositionWhenNotAsked(): void
    {
        $resource = (new SessionResourceTransformer())->transform([
            'session' => $this->session(new SessionPosition(page: 504, name: 'Sessions', urlOptions: null, reactUrl: null)),
            'withConnectionDetails' => false,
            'withLdap' => false,
            'actions' => null,
        ]);

        self::assertNull($resource->ipAddress);
        self::assertNull($resource->position);
        self::assertSame('jane', $resource->user->name);
        self::assertNotNull($resource->lastRequest);
    }

    public function testItTellsTheActionsTheViewerMayTake(): void
    {
        $resource = (new SessionResourceTransformer())->transform([
            'session' => $this->session(null),
            'withConnectionDetails' => true,
            'withLdap' => false,
            'actions' => [
                'logOut' => ['isGranted' => true, 'refusal' => null],
                'requestLdapSynchronization' => ['isGranted' => false, 'refusal' => SessionActionRefusalEnum::LdapAuthenticationDisabled],
            ],
        ]);

        self::assertTrue($resource->actions?->logOut);
        self::assertNull($resource->actions->logOutRefusal);
        self::assertFalse($resource->actions->requestLdapSynchronization);
        self::assertSame('ldap_authentication_disabled', $resource->actions->requestLdapSynchronizationRefusal);
    }

    public function testItGivesTheLdapDetailsOfAnLdapUserWhenAsked(): void
    {
        $session = $this->session(null, isLdap: true);

        $resource = (new SessionResourceTransformer())->transform(['session' => $session, 'withConnectionDetails' => true, 'withLdap' => true, 'actions' => null]);

        self::assertSame($session->user->lastLdapSynchronization, $resource->ldap?->lastSynchronization);
    }

    public function testItGivesNoLdapDetailsForAnotherUser(): void
    {
        $resource = (new SessionResourceTransformer())->transform(['session' => $this->session(null, isLdap: false), 'withConnectionDetails' => true, 'withLdap' => true, 'actions' => null]);

        self::assertNull($resource->ldap);
    }

    private function session(?SessionPosition $position, bool $isLdap = false, bool $isAdmin = true, bool $isCloudAdmin = false): UserSession
    {
        return new UserSession(
            id: 7,
            user: new SessionUser(
                id: new UserId(3),
                name: 'jane',
                isAdmin: $isAdmin,
                isCloudAdmin: $isCloudAdmin,
                isEnabled: false,
                isLdap: $isLdap,
                lastLdapSynchronization: new \DateTimeImmutable('@1690000000'),
            ),
            ipAddress: '192.0.2.7',
            lastRequest: new \DateTimeImmutable('@1700000000'),
            position: $position,
        );
    }
}
