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

namespace Tests\www\class;

use CentreonAuth;
use CentreonAuthLDAP;
use CentreonDB;
use CentreonDBStatement;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tests\www\class\Double\FakeCentreonAuthLDAP;

class CentreonAuthTest extends TestCase
{
    private const PASSWORD = 'user-password';
    private const CONTACT_DN = 'uid=u1,ou=A,dc=centreon,dc=com';

    /** @var list<int> LDAP configurations the password was checked against, in order */
    private array $attempts = [];

    /** @var array<int, int> password check result of each enabled LDAP configuration (3, 5 and 7) */
    private array $ldapResults = [];

    public function testLinkedContactIsOnlyCheckedAgainstItsOwnConfiguration(): void
    {
        $this->ldapResults = [
            3 => CentreonAuth::PASSWORD_INVALID,
            5 => CentreonAuth::PASSWORD_INVALID,
            7 => CentreonAuth::PASSWORD_VALID,
        ];

        $passwordCheck = $this->checkPassword(['contact_ldap_dn' => self::CONTACT_DN, 'ar_id' => '3']);

        self::assertSame([3], $this->attempts);
        self::assertSame(CentreonAuth::PASSWORD_INVALID, $passwordCheck);
    }

    public function testLinkedContactIsRefusedWhenItsConfigurationIsDisabled(): void
    {
        $this->ldapResults = [
            3 => CentreonAuth::PASSWORD_VALID,
            5 => CentreonAuth::PASSWORD_VALID,
            7 => CentreonAuth::PASSWORD_VALID,
        ];

        $passwordCheck = $this->checkPassword(['contact_ldap_dn' => self::CONTACT_DN, 'ar_id' => '9']);

        self::assertSame([], $this->attempts);
        self::assertSame(CentreonAuth::PASSWORD_INVALID, $passwordCheck);
    }

    public function testContactWithDirectoryAccountButNoConfigurationTriesEveryConfiguration(): void
    {
        $this->ldapResults = [
            3 => CentreonAuth::PASSWORD_INVALID,
            5 => CentreonAuth::PASSWORD_VALID,
            7 => CentreonAuth::PASSWORD_VALID,
        ];

        $passwordCheck = $this->checkPassword(['contact_ldap_dn' => self::CONTACT_DN, 'ar_id' => null]);

        self::assertSame([3, 5], $this->attempts);
        self::assertSame(CentreonAuth::PASSWORD_VALID, $passwordCheck);
    }

    public function testLocalPasswordIsUsedWhenOwnDirectoryIsUnreachable(): void
    {
        $this->ldapResults = [
            3 => CentreonAuth::PASSWORD_CANNOT_BE_VERIFIED,
            5 => CentreonAuth::PASSWORD_INVALID,
            7 => CentreonAuth::PASSWORD_INVALID,
        ];

        $passwordCheck = $this->checkPassword([
            'contact_ldap_dn' => self::CONTACT_DN,
            'ar_id' => '3',
            'contact_passwd' => password_hash(self::PASSWORD, CentreonAuth::PASSWORD_HASH_ALGORITHM, ['cost' => 4]),
        ]);

        self::assertSame([3], $this->attempts);
        self::assertSame(CentreonAuth::PASSWORD_VALID, $passwordCheck);
    }

    public function testContactWithoutDirectoryAccountTriesEveryConfiguration(): void
    {
        $this->ldapResults = [
            3 => CentreonAuth::PASSWORD_INVALID,
            5 => CentreonAuth::PASSWORD_INVALID,
            7 => CentreonAuth::PASSWORD_INVALID,
        ];

        $passwordCheck = $this->checkPassword(['contact_ldap_dn' => null, 'ar_id' => null]);

        self::assertSame([3, 5, 7], $this->attempts);
        self::assertSame(CentreonAuth::PASSWORD_INVALID, $passwordCheck);
    }

    /**
     * Checks the password of an LDAP contact named u1, the enabled LDAP configurations being 3, 5 and 7.
     *
     * @param array<string, mixed> $contact
     */
    private function checkPassword(array $contact): mixed
    {
        // The constructor loads the contact and checks its password: build the object without it.
        $authentication = new class (
            $this->configurationDb(),
            ['contact_alias' => 'u1', 'contact_auth_type' => CentreonAuth::AUTH_TYPE_LDAP, ...$contact],
            $this->createLdapAuthentication(...)
        ) extends CentreonAuth {
            /**
             * @param array<string, mixed> $userInfos
             * @param \Closure(int): CentreonAuthLDAP $ldapAuthenticationFactory
             */
            public function __construct(
                CentreonDB $pearDB,
                array $userInfos,
                private readonly \Closure $ldapAuthenticationFactory,
            ) {
                $this->pearDB = $pearDB;
                $this->userInfos = $userInfos;
                $this->login = 'u1';
                $this->autologin = 0;
            }

            protected function createLdapAuthentication(int $arId): CentreonAuthLDAP
            {
                return ($this->ldapAuthenticationFactory)($arId);
            }
        };

        (new ReflectionMethod(CentreonAuth::class, 'checkPassword'))->invoke($authentication, self::PASSWORD);

        return $authentication->passwdOk;
    }

    private function createLdapAuthentication(int $arId): CentreonAuthLDAP
    {
        $this->attempts[] = $arId;

        return new FakeCentreonAuthLDAP($this->ldapResults[$arId]);
    }

    private function configurationDb(): CentreonDB
    {
        $enabledConfigurations = $this->createMock(CentreonDBStatement::class);
        $enabledConfigurations->method('fetch')->willReturnOnConsecutiveCalls(
            ['ar_id' => '3'],
            ['ar_id' => '5'],
            ['ar_id' => '7'],
            false
        );
        $db = $this->createMock(CentreonDB::class);
        $db->method('query')->willReturn($enabledConfigurations);

        return $db;
    }
}
