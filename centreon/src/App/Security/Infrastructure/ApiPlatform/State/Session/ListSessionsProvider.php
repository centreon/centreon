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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Model\Session\UserSession;
use App\Security\Domain\Repository\LdapSettingsRepository;
use App\Security\Domain\Repository\UserSessionRepository;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Domain\Security\SessionPermissionEnum;
use App\Security\Infrastructure\ApiPlatform\Resource\Session\SessionResource;
use App\Security\Infrastructure\Security\SessionActionVoter;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-import-type SessionToTransformTypeAlias from SessionResourceTransformer
 * @phpstan-import-type SessionActionDecisionTypeAlias from SessionResourceTransformer
 *
 * @implements ProviderInterface<SessionResource>
 */
final readonly class ListSessionsProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<SessionToTransformTypeAlias, SessionResource> $transformer
     */
    public function __construct(
        private UserSessionRepository $repository,
        private LdapSettingsRepository $ldapSettings,
        private Security $security,
        #[Autowire(service: SessionResourceTransformer::class)]
        private TransformerInterface $transformer,
    ) {
    }

    /**
     * @return list<SessionResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $mayLogOut = $this->security->isGranted(SessionActionEnum::CloseUserSessions->value);
        $mayRequestLdapSynchronization = $this->security->isGranted(SessionActionEnum::RequestLdapSynchronization->value);
        // read once: while it is disabled, the request endpoint refuses every user
        $isLdapAuthenticationEnabled = $mayRequestLdapSynchronization && $this->ldapSettings->isAuthenticationEnabled();
        // withheld, not hidden by the page: sent as null
        $withConnectionDetails = $this->security->isGranted(SessionPermissionEnum::CanReadConnectionDetails->value);

        return array_values(array_map(
            fn (UserSession $session): SessionResource => $this->transformer->transform([
                'session' => $session,
                'withConnectionDetails' => $withConnectionDetails,
                // the LDAP details serve the synchronization: only a viewer who may request it gets them
                'withLdap' => $mayRequestLdapSynchronization,
                'actions' => $mayLogOut || $mayRequestLdapSynchronization ? [
                    'logOut' => $this->decide(SessionActionEnum::CloseUserSessions, $session->user),
                    'requestLdapSynchronization' => $this->decideLdapSynchronization($session->user, $isLdapAuthenticationEnabled),
                ] : null,
            ]),
            $this->repository->findAll()->toArray(),
        ));
    }

    /**
     * The voter decides for the user, as it does when the action endpoint asks it, and tells why it refuses.
     *
     * @return SessionActionDecisionTypeAlias
     */
    private function decide(SessionActionEnum $action, SessionUser $user): array
    {
        $decision = $this->security->getAccessDecision($action->value, $user);
        $refusal = null;
        foreach ($decision->votes as $vote) {
            $refusal ??= $vote->extraData[SessionActionVoter::REFUSAL] ?? null;
        }

        return [
            'isGranted' => $decision->isGranted,
            'refusal' => ! $decision->isGranted && $refusal instanceof SessionActionRefusalEnum ? $refusal : null,
        ];
    }

    /**
     * @return SessionActionDecisionTypeAlias
     */
    private function decideLdapSynchronization(SessionUser $user, bool $isLdapAuthenticationEnabled): array
    {
        $decision = $this->decide(SessionActionEnum::RequestLdapSynchronization, $user);

        return $decision['isGranted'] && ! $isLdapAuthenticationEnabled
            ? ['isGranted' => false, 'refusal' => SessionActionRefusalEnum::LdapAuthenticationDisabled]
            : $decision;
    }
}
