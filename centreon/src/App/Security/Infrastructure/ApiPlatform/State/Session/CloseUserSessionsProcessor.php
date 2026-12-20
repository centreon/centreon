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

use ApiPlatform\Metadata\Exception\AccessDeniedException;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\Application\Command\CloseUserSessionsCommand;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\OwnSessionsException;
use App\Security\Domain\Exception\SessionUserNotFoundException;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\SessionActionVoter;
use App\Shared\Application\Command\CommandBus;
use Symfony\Bundle\SecurityBundle\Security;
use Webmozart\Assert\Assert;

/**
 * The operation's security checks the action without a target; the voter is asked again here with the target user,
 * once loaded.
 *
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class CloseUserSessionsProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private SessionUserRepository $users,
        private Security $security,
        private SessionActionAudit $audit,
    ) {
    }

    /**
     * @throws SessionUserNotFoundException
     * @throws AccessDeniedException
     * @throws OwnSessionsException
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $actor = $this->security->getUser();
        Assert::isInstanceOf($actor, CredentialUser::class);
        $actorId = $actor->credential->userId;

        // the route only matches a positive integer, which may still exceed the integer range
        $userId = filter_var($uriVariables['userId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            throw new SessionUserNotFoundException(null);
        }
        $userId = new UserId($userId);

        $user = $this->users->find($userId);
        if (! $user instanceof SessionUser) {
            throw new SessionUserNotFoundException($userId);
        }

        $decision = $this->security->getAccessDecision(SessionActionEnum::CloseUserSessions->value, $user);
        if (! $decision->isGranted) {
            $this->audit->refused(SessionActionEnum::CloseUserSessions, $actorId, $userId, SessionActionVoter::refusalOf($decision));

            throw new AccessDeniedException('You are not allowed to disconnect this user');
        }

        try {
            $endedSessions = $this->commandBus->execute(new CloseUserSessionsCommand($userId, $actor->credential->actingUser()));
        } catch (OwnSessionsException $exception) {
            // the voter refuses it first: the handler checks it again
            $this->audit->refused(SessionActionEnum::CloseUserSessions, $actorId, $userId, SessionActionRefusalEnum::OwnSessions);

            throw $exception;
        }
        Assert::integer($endedSessions);

        $this->audit->committed('A user was logged out of every browser', $actorId, $userId, $endedSessions);
    }
}
