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

namespace App\Security\Infrastructure\ApiPlatform\State\Session;

use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The audit trail of the actions of the Administration > Sessions page, on the authentication channel, which
 * production keeps (access.log) with the logins and logouts. Ids only: no name reaches the logs.
 */
final readonly class SessionActionAudit
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.authentication')]
        private LoggerInterface $auditLogger,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * An attempt refused before anything changed.
     *
     * @param ?SessionActionRefusalEnum $refusal null when the refusal is not about the user acted on
     */
    public function refused(
        SessionActionEnum $action,
        UserId $actorId,
        UserId $userId,
        ?SessionActionRefusalEnum $refusal,
    ): void {
        $this->auditLogger->warning('An action on the sessions of a user was refused', [
            'actor_id' => $actorId->value,
            'user_id' => $userId->value,
            'action' => $action->value,
            'refusal' => $refusal?->value,
        ]);
    }

    /**
     * An action committed. Never fails: the request must still tell that the action was taken.
     */
    public function committed(string $message, UserId $actorId, UserId $userId, int $endedSessions): void
    {
        $context = [
            'actor_id' => $actorId->value,
            'user_id' => $userId->value,
            'ended_sessions' => $endedSessions,
        ];

        try {
            $this->auditLogger->notice($message, $context);
        } catch (\Throwable $exception) {
            try {
                $this->logger->critical('Action committed, audit record lost: ' . $message, [
                    ...$context,
                    'exception' => $exception,
                ]);
            } catch (\Throwable) {
                // no log is left to tell it: the request still tells the action was taken
            }
        }
    }
}
