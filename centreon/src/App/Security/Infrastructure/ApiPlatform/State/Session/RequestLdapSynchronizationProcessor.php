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
use App\Security\Application\Command\RequestLdapSynchronizationCommand;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Exception\SessionUserNotFoundException;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\SessionUserRepository;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Application\Command\CommandBus;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * The operation's security checks the action without a target; the voter is asked again here with the target user,
 * once loaded.
 *
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class RequestLdapSynchronizationProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBus $commandBus,
        private SessionUserRepository $users,
        private Security $security,
        // kept in production (access.log), with the logins and logouts
        #[Autowire(service: 'monolog.logger.authentication')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws SessionUserNotFoundException
     * @throws AccessDeniedException
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $actor = $this->security->getUser();
        Assert::isInstanceOf($actor, CredentialUser::class);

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

        if (! $this->security->isGranted(SessionActionEnum::RequestLdapSynchronization->value, $user)) {
            throw new AccessDeniedException('You are not allowed to request an LDAP synchronization of this user');
        }

        $endedSessions = $this->commandBus->execute(new RequestLdapSynchronizationCommand($userId, $actor->credential->actingUser()));
        Assert::integer($endedSessions);

        // ids only: no name reaches the logs
        $this->logger->notice('The LDAP synchronization of a user was requested: their sessions ended', [
            'actor_id' => $actor->credential->userId->value,
            'user_id' => $userId->value,
            'ended_sessions' => $endedSessions,
        ]);
    }
}
