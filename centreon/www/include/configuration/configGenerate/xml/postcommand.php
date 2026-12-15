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

use Centreon\Domain\Contact\Interfaces\ContactRepositoryInterface;
use Centreon\Domain\Gorgone\Interfaces\ResponseInterface;
use Core\Contact\Domain\AdminResolver;
use Core\Security\AccessGroup\Application\Repository\ReadAccessGroupRepositoryInterface;

if (! isset($_POST['poller'])) {
    exit();
}

require_once realpath(__DIR__ . '/../../../../../config/centreon.config.php');
require_once _CENTREON_PATH_ . '/www/class/centreonDB.class.php';
require_once _CENTREON_PATH_ . '/www/class/centreonXML.class.php';
require_once _CENTREON_PATH_ . '/www/class/centreonInstance.class.php';
require_once _CENTREON_PATH_ . '/www/class/centreonSession.class.php';
require_once _CENTREON_PATH_ . '/www/include/common/common-Func.php';
require_once _CENTREON_PATH_ . 'bootstrap.php';

$db = new CentreonDB();
$kernel = App\Kernel::createForWeb();
CentreonSession::start(1);

$readAccessGroupRepository = $kernel->getContainer()->get(ReadAccessGroupRepositoryInterface::class);
$isCloudPlatform = $kernel->getContainer()->getParameter('env(IS_CLOUD_PLATFORM)');
$adminResolver = new AdminResolver($readAccessGroupRepository, $isCloudPlatform);
$readContactRepository = $kernel->getContainer()->get(ContactRepositoryInterface::class);
$contact = $readContactRepository->findBySession(session_id());
// Check Session
if (
    ! CentreonSession::checkSession(session_id(), $db)
    || $contact === null
    || (! $adminResolver->isAdmin($contact) && ! $contact->hasRole('ROLE_GENERATE_CONFIGURATION'))
) {
    echo 'Bad Session';

    exit();
}

// Check CSRF token
if (! isset($_POST['centreon_token']) || ! isCSRFTokenValid()) {
    echo json_encode(['error' => 'Invalid security token']);

    exit;
}
purgeCSRFToken();

$pollers = explode(',', $_POST['poller']);

$xml = new CentreonXML();
$gorgoneService = $kernel->getContainer()->get(Centreon\Domain\Gorgone\Interfaces\GorgoneServiceInterface::class);

$res = $db->query("SELECT `id` FROM `nagios_server` WHERE `localhost` = '1'");
$idCentral = (int) $res->fetch(PDO::FETCH_COLUMN);

$res = $db->query("SELECT `name`, `id`, `localhost`
    FROM `nagios_server`
    WHERE `ns_activate` = '1'
    ORDER BY `name` ASC");
/**
 * Waits until Gorgone has run the command, then returns whether it succeeded and what it printed.
 *
 * @return array{ok: bool, output: string}
 */
function waitForCommandResult(ResponseInterface $response, int $timeout): array
{
    // Gorgone logs the result of each command with this code, between its begin and end logs.
    $commandResultCode = 100;
    $deadline = time() + $timeout;
    do {
        $actionLogs = $response->getActionLogs();
        $lastActionLog = $actionLogs === [] ? null : end($actionLogs);
        $finished = $lastActionLog !== null
            && in_array($lastActionLog->getCode(), [ResponseInterface::STATUS_OK, ResponseInterface::STATUS_ERROR], true);
        if (! $finished) {
            if (time() >= $deadline) {
                return ['ok' => false, 'output' => _('No result from Gorgone before the timeout')];
            }
            usleep(500000);
        }
    } while (! $finished);

    if ($lastActionLog->getCode() === ResponseInterface::STATUS_ERROR) {
        $data = json_decode($lastActionLog->getData(), true);

        return ['ok' => false, 'output' => (string) ($data['message'] ?? $response->getError() ?? '')];
    }

    foreach ($actionLogs as $actionLog) {
        if ($actionLog->getCode() === $commandResultCode) {
            $data = json_decode($actionLog->getData(), true);
            $exitCode = $data['result']['exit_code'] ?? null;

            return ['ok' => $exitCode === 0, 'output' => (string) ($data['result']['stdout'] ?? '')];
        }
    }

    return ['ok' => true, 'output' => ''];
}

$commandTimeout = 30;
$xml->startElement('response');
$xml->startElement('commands');
$ok = true;
$instanceObj = new CentreonInstance($db);

while ($row = $res->fetch(PDO::FETCH_ASSOC)) {
    if ($pollers == 0 || in_array($row['id'], $pollers)) {
        $commands = $instanceObj->getCommandData($row['id']);
        foreach ($commands as $command) {
            $requestData = json_encode(
                [
                    [
                        'command' => $command['command_line'],
                        'timeout' => $commandTimeout,
                        'continue_on_error' => true,
                    ],
                ]
            );
            try {
                $gorgoneCommand = new Centreon\Domain\Gorgone\Command\Command($idCentral, $requestData);
                // A few more seconds than the command timeout, for Gorgone to log the result.
                $result = waitForCommandResult($gorgoneService->send($gorgoneCommand), $commandTimeout + 5);
            } catch (Exception $exception) {
                $result = ['ok' => false, 'output' => $exception->getMessage()];
            }
            $ok = $ok && $result['ok'];
            $xml->startElement('command');
            $xml->writeAttribute('poller', $row['name']);
            $xml->writeAttribute('name', $command['command_name']);
            $xml->writeAttribute('status', $result['ok'] ? 'ok' : 'nok');
            $xml->writeElement('output', $result['output']);
            $xml->endElement();
        }
    }
}
$xml->endElement();
$statusStr = $ok === false ? "<b><font color='red'>NOK</font></b>" : "<b><font color='green'>OK</font></b>";

$xml->writeElement('status', $statusStr);
$xml->writeElement('statuscode', $ok ? '0' : '1');
$xml->endElement();
header('Content-Type: application/xml');
header('Cache-Control: no-cache');
header('Expires: 0');
header('Cache-Control: no-cache, must-revalidate');
$xml->output();
