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

namespace App\Security\Infrastructure\Security;

use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\Permission;
use App\Security\Domain\Model\Session\SessionUser;
use App\Security\Domain\Repository\LdapSettingsRepository;
use App\Security\Domain\Security\SessionActionEnum;
use App\Security\Domain\Security\SessionActionRefusalEnum;
use App\Security\Domain\Security\SessionPermissionEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants the actions with the read-write access to the Sessions menu, which a Centreon administrator has. From the
 * web interface only: never to a request authenticated by an API token.
 *
 * Given the user acted on as subject, it also refuses, and records why in the vote's extra data:
 * - acting on one's own sessions: logging oneself out, or ending one's sessions for an LDAP synchronization, would
 *   end the very session the request comes from;
 * - acting on a Centreon or a Cloud administrator, to anybody but a Centreon administrator: a menu right must not
 *   let its holder log out the administrators who granted it;
 * - requesting the LDAP synchronization of a user who does not log in through LDAP, or of anybody while LDAP
 *   authentication is disabled.
 *
 * @extends Voter<value-of<SessionActionEnum>, ?SessionUser>
 */
final class SessionActionVoter extends Voter
{
    /** The key of the {@see SessionActionRefusalEnum} in the extra data of a vote refusing an action on a user. */
    public const REFUSAL = 'refusal';

    public function __construct(
        private readonly WebSessionRequest $webSessionRequest,
        private readonly LdapSettingsRepository $ldapSettings,
    ) {
    }

    /**
     * Why the decision refuses an action on a user, as this voter told it; null when it grants it, or refuses it for
     * another reason than the user.
     */
    public static function refusalOf(AccessDecision $decision): ?SessionActionRefusalEnum
    {
        if ($decision->isGranted) {
            return null;
        }

        foreach ($decision->votes as $vote) {
            $refusal = $vote->extraData[self::REFUSAL] ?? null;
            if ($refusal instanceof SessionActionRefusalEnum) {
                return $refusal;
            }
        }

        return null;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return SessionActionEnum::tryFrom($attribute) !== null && ($subject === null || $subject instanceof SessionUser);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (! $user instanceof CredentialUser) {
            $vote?->addReason('The user is not logged in.');

            return false;
        }

        if (! $this->webSessionRequest->isCurrent()) {
            $vote?->addReason('The sessions are reserved to the web interface.');

            return false;
        }

        if (! $user->credential->isPermissionGranted(new Permission(SessionPermissionEnum::CanReadAndWrite->value))) {
            $vote?->addReason('The user has no read-write access to the sessions.');

            return false;
        }

        if (! $subject instanceof SessionUser) {
            return true;
        }

        $refusal = $this->refusal(SessionActionEnum::from($attribute), $user->credential, $subject);
        if (! $refusal instanceof SessionActionRefusalEnum) {
            return true;
        }

        if ($vote instanceof Vote) {
            $vote->addReason(match ($refusal) {
                SessionActionRefusalEnum::OwnSessions => 'The user may not act on their own sessions.',
                SessionActionRefusalEnum::AdministratorSessions => 'Only an administrator may act on the sessions of an administrator.',
                SessionActionRefusalEnum::NotAnLdapUser => 'The user acted on does not log in through LDAP.',
                SessionActionRefusalEnum::LdapAuthenticationDisabled => 'LDAP authentication is disabled.',
            });
            $vote->extraData[self::REFUSAL] = $refusal;
        }

        return false;
    }

    private function refusal(SessionActionEnum $action, Credential $actor, SessionUser $subject): ?SessionActionRefusalEnum
    {
        if ($subject->id->value === $actor->userId->value) {
            return SessionActionRefusalEnum::OwnSessions;
        }

        if (($subject->isAdmin || $subject->isCloudAdmin) && ! $actor->isSuperAdmin()) {
            return SessionActionRefusalEnum::AdministratorSessions;
        }

        if ($action === SessionActionEnum::RequestLdapSynchronization && ! $subject->isLdap) {
            return SessionActionRefusalEnum::NotAnLdapUser;
        }

        // without LDAP authentication, nobody logs in through a directory: there is nothing to synchronize
        if ($action === SessionActionEnum::RequestLdapSynchronization && ! $this->ldapSettings->isAuthenticationEnabled()) {
            return SessionActionRefusalEnum::LdapAuthenticationDisabled;
        }

        return null;
    }
}
