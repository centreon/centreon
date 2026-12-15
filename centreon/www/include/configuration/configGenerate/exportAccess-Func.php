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
use Centreon\Domain\Contact\Interfaces\ContactServiceInterface;

/**
 * Returns the user calling an export script, from its API token or its web session.
 * Answers an error and stops the script when the user is unknown or may not generate the configuration.
 *
 * @param CentreonXML $xml
 * @param CentreonDB $pearDB
 *
 * @return Centreon
 */
function getExportUser(CentreonXML $xml, $pearDB): Centreon
{
    if (isset($_SERVER['HTTP_X_AUTH_TOKEN'])) {
        $kernel = new Kernel('prod', false);
        $kernel->boot();

        $container = $kernel->getContainer();
        if ($container == null) {
            throw new Exception(_('Unable to load the Symfony container'));
        }
        $contactService = $container->get(ContactServiceInterface::class);
        $contact = $contactService->findByAuthenticationToken($_SERVER['HTTP_X_AUTH_TOKEN']);
        if ($contact === null) {
            $xml->startElement('response');
            $xml->writeElement('status', "<b><font color='red'>NOK</font></b>");
            $xml->writeElement('statuscode', 1);
            $xml->writeElement('error', 'Contact not found');
            $xml->endElement();

            if (! headers_sent()) {
                header('Content-Type: application/xml');
                header('Cache-Control: no-cache');
                header('Expires: 0');
                header('Cache-Control: no-cache, must-revalidate');
            }

            $xml->output();

            exit();
        }
        $centreon = new Centreon([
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
    } else {
        // Check Session
        CentreonSession::start(1);
        if (! CentreonSession::checkSession(session_id(), $pearDB)) {
            echo 'Bad Session';

            exit();
        }
        $centreon = $_SESSION['centreon'];
    }

    if (! $centreon->user->admin && $centreon->user->access->checkAction('generate_cfg') === 0) {
        $xml->startElement('response');
        $xml->writeElement('status', "<b><font color='red'>NOK</font></b>");
        $xml->writeElement('statuscode', 1);
        $xml->writeElement('error', 'You are not allowed to generate configuration');
        $xml->endElement();

        if (! headers_sent()) {
            header('HTTP/1.1 403 Forbidden');
            header('Content-Type: application/xml');
            header('Cache-Control: no-cache, must-revalidate');
            header('Expires: 0');
        }

        $xml->output();

        exit();
    }

    return $centreon;
}
