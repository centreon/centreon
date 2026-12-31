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

namespace Centreon\Infrastructure\MonitoringServer\Repository;

use Adaptation\Log\Enum\LogChannelEnum;
use Adaptation\Log\Logger;
use Centreon\Domain\Authentication\Exception\AuthenticationException;
use Centreon\Domain\Common\Assertion\Assertion;
use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Exception\TimeoutException;
use Centreon\Domain\MonitoringServer\Interfaces\MonitoringServerConfigurationRepositoryInterface;
use Centreon\Domain\Repository\RepositoryException;
use Centreon\Infrastructure\MonitoringServer\Repository\Exception\MonitoringServerConfigurationRepositoryException;
use DateTime;
use Security\Domain\Authentication\Interfaces\AuthenticationTokenServiceInterface;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * This class is designed to represent the API repository to manage the generation/move/reload of the monitoring
 * server configuration.
 */
class MonitoringServerConfigurationRepositoryApi implements MonitoringServerConfigurationRepositoryInterface
{
    private const STEP_GENERATE = 'generate';
    private const STEP_MOVE = 'move';

    /** @var ContactInterface */
    private $contact;

    /** @var AuthenticationTokenServiceInterface */
    private $authenticationTokenService;

    /** @var HttpClientInterface */
    private $httpClient;

    /** @var string */
    private $serverUri;

    /** @var int */
    private $timeout = 60;

    private int $maxConcurrentExports = 2;

    /**
     * @param AuthenticationTokenServiceInterface $authenticationTokenService
     * @param ContactInterface $contact
     * @param HttpClientInterface $httpClient
     */
    public function __construct(
        AuthenticationTokenServiceInterface $authenticationTokenService,
        ContactInterface $contact,
        HttpClientInterface $httpClient,
    ) {
        $this->contact = $contact;
        $this->authenticationTokenService = $authenticationTokenService;
        $this->httpClient = $httpClient;
    }

    /**
     * To be used by the dependency injector to increase the timeout limit.
     *
     * @param int $timeout
     *
     * @return MonitoringServerConfigurationRepositoryApi
     */
    public function setTimeout(int $timeout): self
    {
        $this->timeout = $timeout;

        return $this;
    }

    /**
     * To be used by the dependency injector to set how many monitoring servers are exported at the same time.
     */
    public function setMaxConcurrentExports(int $maxConcurrentExports): self
    {
        $this->maxConcurrentExports = max(1, $maxConcurrentExports);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function synchronizeLdapContactGroups(): void
    {
        $this->callHttp('syncLdapContactGroups.php', '');
    }

    /**
     * @inheritDoc
     */
    public function generateConfiguration(int $monitoringServerId): void
    {
        $this->callHttp('generateFiles.php', 'generate=true&debug=true&poller=' . $monitoringServerId);
    }

    /**
     * @inheritDoc
     */
    public function moveExportFiles(int $monitoringServerId): void
    {
        $this->callHttp('moveFiles.php', 'poller=' . $monitoringServerId);
    }

    /**
     * Each server is generated then moved by its own requests. Up to maxConcurrentExports servers run at the same
     * time, and a server is moved as soon as its generation ends.
     *
     * @inheritDoc
     */
    public function generateAndMoveConfigurations(array $monitoringServerIds): array
    {
        $waitingServerIds = array_values($monitoringServerIds);
        /** @var array<int, array{response: ResponseInterface, serverId: int, step: string}> $runningRequests */
        $runningRequests = [];
        $errors = [];

        while ($waitingServerIds !== [] || $runningRequests !== []) {
            while ($waitingServerIds !== [] && count($runningRequests) < $this->maxConcurrentExports) {
                $serverId = array_shift($waitingServerIds);
                $this->startExportStep($runningRequests, $errors, $serverId, self::STEP_GENERATE);
            }
            if ($runningRequests === []) {
                continue;
            }

            $responses = array_column($runningRequests, 'response');
            foreach ($this->httpClient->stream($responses) as $response => $chunk) {
                $requestId = spl_object_id($response);
                ['serverId' => $serverId, 'step' => $step] = $runningRequests[$requestId];
                try {
                    // Reading the chunk first marks an error chunk (timeout, network) as handled, so it does not
                    // throw again when destroyed. Reading the status keeps the stream from throwing on an error
                    // status, outside this try.
                    $isLast = $chunk->isLast();
                    $response->getStatusCode();
                    if (! $isLast) {
                        continue;
                    }
                    $this->checkResponse($response);
                } catch (\Throwable $ex) {
                    unset($runningRequests[$requestId]);
                    $errors[$serverId] = $this->convertException($ex);
                    $this->logStepDuration($serverId, $step, $response, false);

                    break;
                }

                unset($runningRequests[$requestId]);
                $this->logStepDuration($serverId, $step, $response, true);
                if ($step === self::STEP_GENERATE) {
                    $this->startExportStep($runningRequests, $errors, $serverId, self::STEP_MOVE);
                }

                // Leave the stream to start the next servers in the freed slot.
                break;
            }
        }

        return $errors;
    }

    /**
     * @inheritDoc
     */
    public function reloadConfiguration(int $monitoringServerId): void
    {
        $this->callHttp('restartPollers.php', 'mode=1&poller=' . $monitoringServerId);
    }

    private function logStepDuration(int $serverId, string $step, ResponseInterface $response, bool $succeeded): void
    {
        Logger::create(LogChannelEnum::WEB)->info('Configuration export step finished', [
            'monitoring_server_id' => $serverId,
            'step' => $step,
            'succeeded' => $succeeded,
            'duration_seconds' => round((float) $response->getInfo('total_time'), 1),
        ]);
    }

    /**
     * @param array<int, array{response: ResponseInterface, serverId: int, step: string}> $runningRequests
     * @param array<int, \Throwable> $errors
     */
    private function startExportStep(array &$runningRequests, array &$errors, int $serverId, string $step): void
    {
        try {
            $response = $step === self::STEP_GENERATE
                ? $this->sendRequest('generateFiles.php', 'generate=true&debug=true&poller=' . $serverId)
                : $this->sendRequest('moveFiles.php', 'poller=' . $serverId);
            $runningRequests[spl_object_id($response)] = [
                'response' => $response,
                'serverId' => $serverId,
                'step' => $step,
            ];
        } catch (\Throwable $ex) {
            $errors[$serverId] = $this->convertException($ex);
        }
    }

    /**
     * @throws \Assert\AssertionFailedException
     */
    private function initUri(): void
    {
        if ($this->serverUri === null) {
            $serverScheme = $_SERVER['REQUEST_SCHEME'] ?: 'http';
            Assertion::notEmpty($_SERVER['SERVER_NAME']);
            Assertion::notEmpty($_SERVER['REQUEST_URI']);
            $prefixUri = explode('/', $_SERVER['REQUEST_URI'])[1];
            // ex: http://localhost:80/centreon
            $this->serverUri = $serverScheme . '://' . $_SERVER['SERVER_NAME'] . '/' . $prefixUri;
        }
    }

    /**
     * @param string $filePath
     * @param string $payloadBody
     *
     * @throws RepositoryException
     * @throws TimeoutException
     * @throws AuthenticationException
     */
    private function callHttp(string $filePath, string $payloadBody): void
    {
        try {
            $this->checkResponse($this->sendRequest($filePath, $payloadBody));
        } catch (\Throwable $ex) {
            throw $this->convertException($ex);
        }
    }

    /**
     * Starts the request without waiting for its response, so that several requests can run at the same time.
     *
     * @throws AuthenticationException
     * @throws \Throwable
     */
    private function sendRequest(string $filePath, string $payloadBody): ResponseInterface
    {
        $this->initUri();
        $fullUriPath = $this->serverUri . '/include/configuration/configGenerate/xml/' . $filePath;

        $authenticationTokens = $this->authenticationTokenService->findByContact($this->contact);
        if ($authenticationTokens === null) {
            throw AuthenticationException::authenticationTokenNotFound();
        }
        $providerToken = $authenticationTokens->getProviderToken();
        if (
            $providerToken->getExpirationDate() !== null
            && $providerToken->getExpirationDate()->getTimestamp() < (new DateTime())->getTimestamp()
        ) {
            throw AuthenticationException::authenticationTokenExpired();
        }

        $optionPayload = [
            'proxy' => null,
            'no_proxy' => '*',
            'verify_peer' => false,
            'headers' => ['X-AUTH-TOKEN' => $providerToken->getToken()],
            'body' => $payloadBody,
            'timeout' => $this->timeout,
            // The idle timeout is shared by the concurrent requests: it alone does not bound each export.
            'max_duration' => $this->timeout,
        ];

        $optionPayload['verify_host'] = $optionPayload['verify_peer'];

        return $this->httpClient->request('POST', $fullUriPath, $optionPayload);
    }

    /**
     * @throws RepositoryException
     * @throws \Throwable
     */
    private function checkResponse(ResponseInterface $response): void
    {
        if ($response->getStatusCode() !== 200) {
            throw MonitoringServerConfigurationRepositoryException::apiRequestFailed($response->getStatusCode());
        }

        $xml = $response->getContent();
        if (! empty($xml)) {
            if (($element = simplexml_load_string($xml)) !== false) {
                if ((string) $element->statuscode !== '0') {
                    throw new RepositoryException((string) $element->error);
                }
            }
        } else {
            throw MonitoringServerConfigurationRepositoryException::responseEmpty();
        }
    }

    private function convertException(\Throwable $ex): \Throwable
    {
        if ($ex instanceof RepositoryException || $ex instanceof AuthenticationException) {
            return $ex;
        }
        if ($ex instanceof \Assert\AssertionFailedException) {
            return MonitoringServerConfigurationRepositoryException::errorWhenInitializingApiUri();
        }
        if ($ex instanceof TransportException && $this->isTimeout($ex)) {
            return MonitoringServerConfigurationRepositoryException::timeout($ex);
        }

        return MonitoringServerConfigurationRepositoryException::unexpectedError($ex);
    }

    /**
     * The HTTP client reports an idle timeout ("Idle timeout reached") and a reached max_duration
     * ("Max duration was reached", or curl's "Operation timed out") with different messages.
     */
    private function isTimeout(TransportException $ex): bool
    {
        $message = mb_strtolower($ex->getMessage());

        return str_contains($message, 'timeout')
            || str_contains($message, 'timed out')
            || str_contains($message, 'max duration');
    }
}
