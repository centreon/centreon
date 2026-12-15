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

use App\Kernel;
use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Contact\Interfaces\ContactServiceInterface;

/**
 * Stops the export script unless its caller is authenticated, by a valid API token or a valid web session.
 *
 * @param CentreonXML $xml
 * @param CentreonDB $pearDB
 */
function checkExportAuthentication(CentreonXML $xml, $pearDB): void
{
    if (isset($_SERVER['HTTP_X_AUTH_TOKEN'])) {
        if (findExportTokenContact() === null) {
            exitWithExportError($xml, 'Contact not found');
        }

        return;
    }

    CentreonSession::start(1);
    if (! CentreonSession::checkSession(session_id(), $pearDB)) {
        echo 'Bad Session';

        exit();
    }
}

/**
 * Returns the user calling the export script; checkExportAuthentication() must have accepted the caller.
 */
function getExportUser(): Centreon
{
    $contact = isset($_SERVER['HTTP_X_AUTH_TOKEN']) ? findExportTokenContact() : null;
    if ($contact === null) {
        return $_SESSION['centreon'];
    }

    return new Centreon([
        'contact_id' => $contact->getId(),
        'contact_name' => $contact->getName(),
        'contact_alias' => $contact->getAlias(),
        'contact_email' => $contact->getEmail(),
        'contact_admin' => $contact->isAdmin(),
        'contact_lang' => null,
        'contact_passwd' => null,
        'contact_autologin_key' => null,
        'contact_location' => null,
        'reach_api' => $contact->hasAccessToApiConfiguration(),
        'reach_api_rt' => $contact->hasAccessToApiRealTime(),
        'show_deprecated_pages' => false,
        'show_deprecated_custom_views' => false,
    ]);
}

/**
 * Stops the export script with a 403 unless the user is an admin or may generate the configuration.
 *
 * @param CentreonXML $xml
 * @param Centreon $centreon
 */
function checkExportPermission(CentreonXML $xml, Centreon $centreon): void
{
    if (! $centreon->user->admin && $centreon->user->access->checkAction('generate_cfg') === 0) {
        exitWithExportError($xml, 'You are not allowed to generate configuration', true);
    }
}

/**
 * Returns the contact of the API token of the request, looked up once per request.
 */
function findExportTokenContact(): ?ContactInterface
{
    static $contact = false;
    if ($contact === false) {
        $kernel = new Kernel('prod', false);
        $kernel->boot();
        $container = $kernel->getContainer();
        if ($container === null) {
            throw new Exception(_('Unable to load the Symfony container'));
        }
        $contact = $container->get(ContactServiceInterface::class)
            ->findByAuthenticationToken($_SERVER['HTTP_X_AUTH_TOKEN']);
    }

    return $contact;
}

/**
 * Answers an export error in XML and stops the script.
 *
 * @param CentreonXML $xml
 * @param string $error
 * @param bool $forbidden
 */
function exitWithExportError(CentreonXML $xml, string $error, bool $forbidden = false): never
{
    $xml->startElement('response');
    $xml->writeElement('status', "<b><font color='red'>NOK</font></b>");
    $xml->writeElement('statuscode', 1);
    $xml->writeElement('error', $error);
    $xml->endElement();

    if (! headers_sent()) {
        if ($forbidden) {
            header('HTTP/1.1 403 Forbidden');
        }
        header('Content-Type: application/xml');
        header('Cache-Control: no-cache, must-revalidate');
        header('Expires: 0');
    }

    $xml->output();

    exit();
}
