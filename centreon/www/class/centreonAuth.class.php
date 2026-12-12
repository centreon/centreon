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

use Adaptation\Database\Connection\Collection\QueryParameters;
use Adaptation\Database\Connection\ValueObject\QueryParameter;
use Adaptation\Log\Enum\AuthProviderEnum;
use Adaptation\Log\LoggerAuthentication;
use Pimple\Container;

require_once __DIR__ . '/centreonContact.class.php';
require_once __DIR__ . '/centreonAuth.LDAP.class.php';

/**
 * Class
 *
 * @class CentreonAuth
 */
class CentreonAuth
{
    /**
     * The default page has to be Resources status
     */
    public const DEFAULT_PAGE = 200;
    public const PWS_OCCULTATION = '******';
    public const AUTOLOGIN_ENABLE = 1;
    public const AUTOLOGIN_DISABLE = 0;
    public const PASSWORD_HASH_ALGORITHM = PASSWORD_BCRYPT;
    public const PASSWORD_VALID = 1;
    public const PASSWORD_INVALID = 0;
    public const PASSWORD_CANNOT_BE_VERIFIED = -1;
    public const ENCRYPT_MD5 = 1;
    public const ENCRYPT_SHA1 = 2;
    public const AUTH_TYPE_LOCAL = 'local';
    public const AUTH_TYPE_LDAP = 'ldap';

    // Declare Values
    /** @var array */
    public $userInfos;

    // Flags
    /** @var */
    public $passwdOk;

    /** @var string */
    protected $login;

    /** @var string */
    protected $password;

    /** @var */
    protected $enable;

    /** @var */
    protected $userExists;

    /** @var int */
    protected $cryptEngine;

    /** @var int */
    protected $autologin;

    /** @var string[] */
    protected $cryptPossibilities = ['MD5', 'SHA1'];

    /** @var CentreonDB */
    protected $pearDB;

    /** @var int */
    protected $debug;

    /** @var Container */
    protected $dependencyInjector;

    /** @var */
    protected $authType;

    /** @var array */
    protected $ldap_auto_import = [];

    /** @var array */
    protected $ldap_store_password = [];

    /** @var int */
    protected $default_page = self::DEFAULT_PAGE;

    // keep log class
    /** @var CentreonUserLog */
    protected $CentreonLog;

    // Error Message
    /** @var */
    protected $error;

    /**
     * CentreonAuth constructor
     *
     * @param Container $dependencyInjector
     * @param string $username
     * @param string $password
     * @param int $autologin
     * @param CentreonDB $pearDB
     * @param CentreonUserLog $CentreonLog
     * @param int $encryptType
     * @param string $token | for autologin
     *
     * @throws PDOException
     */
    public function __construct(
        $dependencyInjector,
        $username,
        $password,
        $autologin,
        $pearDB,
        $CentreonLog,
        $encryptType = self::ENCRYPT_MD5,
        $token = '',
    ) {
        $this->dependencyInjector = $dependencyInjector;
        $this->CentreonLog = $CentreonLog;
        $this->login = $username;
        $this->password = $password;
        $this->pearDB = $pearDB;
        $this->autologin = $autologin;
        $this->cryptEngine = $encryptType;
        $this->debug = $this->getLogFlag();

        $res = $pearDB->query(
            'SELECT ar.ar_id, ari.ari_value, ari.ari_name '
            . 'FROM auth_ressource_info ari, auth_ressource ar '
            . "WHERE ari_name IN ('ldap_auto_import', 'ldap_store_password') "
            . 'AND ari.ar_id = ar.ar_id '
            . "AND ar.ar_enable = '1'"
        );
        while ($row = $res->fetch()) {
            if ($row['ari_name'] == 'ldap_auto_import' && $row['ari_value']) {
                $this->ldap_auto_import[$row['ar_id']] = $row['ari_value'];
            } elseif ($row['ari_name'] == 'ldap_store_password') {
                $this->ldap_store_password[$row['ar_id']] = $row['ari_value'];
            }
        }
        $this->checkUser($username, $password, $token);
    }

    /**
     * Log enabled
     *
     * @throws PDOException
     * @return int
     */
    protected function getLogFlag()
    {
        $res = $this->pearDB->query("SELECT value FROM options WHERE `key` = 'debug_auth'");
        $data = $res->fetch();

        return $data['value'] ?? 0;
    }

    /**
     * Check if password is ok
     *
     * @param string $password
     * @param string $token
     * @param bool $autoImport
     *
     * @throws PDOException
     * @return void
     */
    protected function checkPassword($password, $token = '', $autoImport = false)
    {
        if (empty($password) && empty($token)) {
            $this->passwdOk = self::PASSWORD_INVALID;

            return;
        }

        if ($this->autologin) {
            $this->checkAutologinKey($password, $token);

            return;
        }

        if ($this->userInfos['contact_auth_type'] === self::AUTH_TYPE_LDAP) {
            $this->checkLdapPassword($password, $autoImport);

            return;
        }

        if (
            empty($this->userInfos['contact_auth_type'])
            || $this->userInfos['contact_auth_type'] === self::AUTH_TYPE_LOCAL
        ) {
            $this->checkLocalPassword($password);

            return;
        }

        $this->passwdOk = self::PASSWORD_INVALID;
    }

    /**
     * Check user password
     *
     * @param string $username
     * @param string $password
     * @param string $token
     *
     * @throws PDOException
     * @return void
     */
    protected function checkUser($username, $password, $token)
    {
        if ($this->autologin == 0 || ($this->autologin && $token != '')) {
            $dbResult = $this->pearDB->prepare(
                "SELECT `contact`.*, `contact_password`.`password` AS `contact_passwd` FROM `contact`
                LEFT JOIN `contact_password` ON `contact_password`.`contact_id` = `contact`.`contact_id`
                WHERE `contact_alias` = :contactAlias
                AND `contact_activate` = '1' AND `contact_register` = '1'
                ORDER BY contact_password.creation_date DESC LIMIT 1"
            );
            $dbResult->bindValue(':contactAlias', $username, PDO::PARAM_STR);
            $dbResult->execute();
            $userInfos = $dbResult->fetch();
        } else {
            $userInfos = $this->pearDB->fetchAssociative(
                <<<'SQL'
                    SELECT * FROM `contact`
                    WHERE MD5(contact_alias) = :contactAlias
                    AND `contact_activate` = '1' AND `contact_register` = '1' LIMIT 1
                    SQL,
                QueryParameters::create([QueryParameter::string('contactAlias', $username)])
            );
        }
        if ($userInfos !== false) {
            $this->userInfos = $userInfos;
            if ($this->userInfos['default_page']) {
                $statement = $this->pearDB->prepare(
                    'SELECT topology_url_opt FROM topology WHERE topology_page = :topology_page'
                );
                $statement->bindValue(':topology_page', (int) $this->userInfos['default_page'], PDO::PARAM_INT);
                $statement->execute();
                if ($statement->rowCount()) {
                    $data = $statement->fetch(PDO::FETCH_ASSOC);
                    $this->userInfos['default_page'] .= $data['topology_url_opt'];
                }
            }

            // Check password matching
            $this->checkPassword($password, $token);
            if ($this->passwdOk == self::PASSWORD_VALID) {
                $authType = $this->userInfos['contact_auth_type'] ?: self::AUTH_TYPE_LOCAL;
                if ((int) $this->autologin === self::AUTOLOGIN_ENABLE) {
                    $provider = AuthProviderEnum::AUTOLOGIN;
                } elseif ($authType === self::AUTH_TYPE_LDAP) {
                    $provider = AuthProviderEnum::LDAP;
                } else {
                    $provider = AuthProviderEnum::LOCAL;
                }
                $this->CentreonLog->setUID($this->userInfos['contact_id']);
                LoggerAuthentication::create()->loginSuccess(
                    sprintf(
                        "[%s] [%s] Authentication succeeded for '%s'",
                        $authType,
                        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                        $username
                    ),
                    (int) $this->userInfos['contact_id'],
                    $provider
                );
            } else {
                $this->setAuthenticationError(
                    $this->userInfos['contact_auth_type'],
                    $username,
                    'invalid credentials'
                );
            }
        } elseif (count($this->ldap_auto_import)) {
            // Add temporary userinfo auth_type
            $this->userInfos['contact_alias'] = $username;
            $this->userInfos['contact_auth_type'] = self::AUTH_TYPE_LDAP;
            $this->userInfos['contact_email'] = '';
            $this->userInfos['contact_pager'] = '';
            $this->checkPassword($password, '', true);
            // Reset userInfos with imported information
            $statement = $this->pearDB->prepare(
                'SELECT * FROM `contact` '
                . 'WHERE `contact_alias` = :contact_alias '
                . "AND `contact_activate` = '1' AND `contact_register` = '1' LIMIT 1"
            );
            $statement->bindValue(':contact_alias', $this->pearDB->escape($username, true), PDO::PARAM_STR);
            $statement->execute();
            if ($statement->rowCount()) {
                $this->userInfos = $statement->fetch(PDO::FETCH_ASSOC);
                if ($this->userInfos['default_page']) {
                    $statement = $this->pearDB->prepare(
                        'SELECT topology_url_opt FROM topology WHERE topology_page = :topology_page'
                    );
                    $statement->bindValue(':topology_page', (int) $this->userInfos['default_page'], PDO::PARAM_INT);
                    $statement->execute();
                    if ($statement->rowCount()) {
                        $data = $statement->fetch(PDO::FETCH_ASSOC);
                        $this->userInfos['default_page'] .= $data['topology_url_opt'];
                    }
                }
            } else {
                $this->setAuthenticationError(self::AUTH_TYPE_LDAP, $username, 'not found');
            }
        } else {
            $this->setAuthenticationError(self::AUTH_TYPE_LOCAL, $username, 'not found');
        }
    }

    /**
     * Crypt String
     * @param $str
     *
     * @return mixed
     */
    protected function myCrypt($str)
    {
        $algo = $this->dependencyInjector['utils']->detectPassPattern($str);
        if (! $algo) {
            switch ($this->cryptEngine) {
                case 1:
                    return $this->dependencyInjector['utils']->encodePass($str, 'md5');
                case 2:
                    return $this->dependencyInjector['utils']->encodePass($str, 'sha1');
                default:
                    return $this->dependencyInjector['utils']->encodePass($str, 'md5');
            }
        } else {
            return $str;
        }
    }

    /**
     * @return int
     */
    protected function getCryptEngine()
    {
        return $this->cryptEngine;
    }

    /**
     * Authentication against the given LDAP configuration
     *
     * @param int $arId
     *
     * @throws PDOException
     * @return CentreonAuthLDAP
     */
    protected function createLdapAuthentication(int $arId): CentreonAuthLDAP
    {
        return new CentreonAuthLDAP(
            $this->pearDB,
            $this->CentreonLog,
            $this->login,
            $this->password,
            $this->userInfos,
            $arId
        );
    }

    /**
     * @return mixed
     */
    protected function userExists()
    {
        return $this->userExists;
    }

    /**
     * @return mixed
     */
    protected function userIsEnable()
    {
        return $this->enable;
    }

    /**
     * @return mixed
     */
    protected function passwordIsOk()
    {
        return $this->passwdOk;
    }

    /**
     * @return mixed
     */
    protected function getAuthType()
    {
        return $this->authType;
    }

    /**
     * Check autologin key
     *
     * @param string $password
     * @param string $token
     */
    private function checkAutologinKey($password, $token): void
    {
        if (
            array_key_exists('contact_oreon', $this->userInfos)
            && $this->userInfos['contact_oreon'] !== '1'
        ) {
            $this->passwdOk = self::PASSWORD_INVALID;

            return;
        }

        if (
            ! empty($this->userInfos['contact_autologin_key'])
            && $this->userInfos['contact_autologin_key'] === $token
        ) {
            $this->passwdOk = self::PASSWORD_VALID;
        } elseif (
            ! empty($password)
            && $this->userInfos['contact_passwd'] === $password
        ) {
            $this->passwdOk = self::PASSWORD_VALID;
        } else {
            $this->passwdOk = self::PASSWORD_INVALID;
        }
    }

    /**
     * Check ldap user password
     *
     * @param string $password
     * @param bool $autoImport
     *
     * @throws PDOException
     */
    private function checkLdapPassword(string $password, bool $autoImport): void
    {
        $res = $this->pearDB->query("SELECT ar_id FROM auth_ressource WHERE ar_enable = '1'");
        $authResources = [];
        while ($row = $res->fetch()) {
            $index = $row['ar_id'];
            if (isset($this->userInfos['ar_id']) && $this->userInfos['ar_id'] == $row['ar_id']) {
                $index = 0;
            }
            $authResources[$index] = $row['ar_id'];
        }

        // A contact linked to a directory account is only checked against its own configuration
        if (! empty($this->userInfos['contact_ldap_dn']) && ! empty($this->userInfos['ar_id'])) {
            $contactArId = (int) $this->userInfos['ar_id'];
            $authResources = in_array($contactArId, array_map('intval', $authResources), true) ? [$contactArId] : [];
            if ($authResources === []) {
                // Its configuration is disabled
                $this->passwdOk = self::PASSWORD_INVALID;

                return;
            }
        }

        foreach ($authResources as $arId) {
            if ($autoImport && ! isset($this->ldap_auto_import[$arId])) {
                continue;
            }
            if ($this->passwdOk == self::PASSWORD_VALID) {
                break;
            }
            $authLDAP = $this->createLdapAuthentication((int) $arId);
            $this->passwdOk = $authLDAP->checkPassword();

            if ($this->passwdOk == self::PASSWORD_VALID) {
                if (isset($this->ldap_store_password[$arId]) && $this->ldap_store_password[$arId]) {
                    if (! isset($this->userInfos['contact_passwd'])) {
                        $hashedPassword = password_hash($this->password, self::PASSWORD_HASH_ALGORITHM);
                        $contact = new CentreonContact($this->pearDB);
                        $contactId = $contact->findContactIdByAlias($this->login);
                        if ($contactId !== null) {
                            $contact->addPasswordByContactId($contactId, $hashedPassword);
                        }
                        // Update password if LDAP authentication is valid but password not up to date in Centreon.
                    } elseif (! password_verify($this->password, $this->userInfos['contact_passwd'])) {
                        $hashedPassword = password_hash($this->password, self::PASSWORD_HASH_ALGORITHM);
                        $contact = new CentreonContact($this->pearDB);
                        $contactId = $contact->findContactIdByAlias($this->login);
                        if ($contactId !== null) {
                            $contact->replacePasswordByContactId(
                                $contactId,
                                $this->userInfos['contact_passwd'],
                                $hashedPassword
                            );
                        }
                    }
                }
                break;
            }
        }

        if ($this->passwdOk == self::PASSWORD_CANNOT_BE_VERIFIED) {
            if (
                ! empty($password)
                && ! empty($this->userInfos['contact_passwd'])
                && password_verify($password, $this->userInfos['contact_passwd'])
            ) {
                $this->passwdOk = self::PASSWORD_VALID;
            } else {
                $this->passwdOk = self::PASSWORD_INVALID;
            }
        }
    }

    /**
     * Check local user password
     *
     * @param string $password
     *
     * @throws PDOException
     */
    private function checkLocalPassword($password): void
    {
        if (empty($password)) {
            $this->passwdOk = self::PASSWORD_INVALID;

            return;
        }

        if (password_verify($password, $this->userInfos['contact_passwd'])) {
            $this->passwdOk = self::PASSWORD_VALID;

            return;
        }

        if (
            (
                str_starts_with($this->userInfos['contact_passwd'], 'md5__')
                && $this->userInfos['contact_passwd'] === $this->myCrypt($password)
            )
            || 'md5__' . $this->userInfos['contact_passwd'] === $this->myCrypt($password)
        ) {
            $newPassword = password_hash($password, self::PASSWORD_HASH_ALGORITHM);
            $statement = $this->pearDB->prepare(
                'UPDATE `contact_password` SET password = :newPassword
                WHERE password = :oldPassword AND contact_id = :contactId'
            );
            $statement->bindValue(':newPassword', $newPassword, PDO::PARAM_STR);
            $statement->bindValue(':oldPassword', $this->userInfos['contact_passwd'], PDO::PARAM_STR);
            $statement->bindValue(':contactId', $this->userInfos['contact_id'], PDO::PARAM_INT);
            $statement->execute();
            $this->passwdOk = self::PASSWORD_VALID;

            return;
        }

        $this->passwdOk = self::PASSWORD_INVALID;
    }

    /**
     * Set authentication error and log it
     *
     * @param string $authenticationType
     * @param string|bool $username
     * @param string $reason
     *
     * @return void
     */
    private function setAuthenticationError(string $authenticationType, $username, string $reason): void
    {
        if (is_string($username) && strlen($username) > 0) {
            //  Take care before modifying this message pattern as it may break tools such as fail2ban
            if ((int) $this->autologin === self::AUTOLOGIN_ENABLE) {
                $provider = AuthProviderEnum::AUTOLOGIN;
            } elseif ($authenticationType === self::AUTH_TYPE_LDAP) {
                $provider = AuthProviderEnum::LDAP;
            } else {
                $provider = AuthProviderEnum::LOCAL;
            }
            LoggerAuthentication::create()->loginFailure(
                sprintf(
                    "[%s] [%s] Authentication failed for '%s' : %s",
                    $authenticationType,
                    $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    $username,
                    $reason
                ),
                null,
                $provider
            );
        }

        $this->error = _('Your credentials are incorrect.');
    }
}
