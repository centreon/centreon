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

namespace Tests\App\Security\Infrastructure\Security;

use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Aggregate\CredentialIdentifier;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Repository\CredentialRepository;
use App\Security\Domain\Repository\TokenRepository;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\SessionAuthenticator;
use App\Security\Infrastructure\Security\TokenAuthenticator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class TokenAuthenticatorTest extends TestCase
{
    public function testItMarksTheAuthenticationAsADirectApiCall(): void
    {
        $authenticator = new TokenAuthenticator(
            self::createStub(CredentialRepository::class),
            self::createStub(TokenRepository::class),
            new NullLogger(),
        );
        $user = new CredentialUser(new Credential(new CredentialIdentifier('jdoe'), new UserId(42), active: true));

        $token = $authenticator->createToken(new SelfValidatingPassport(new UserBadge('jdoe', static fn (): CredentialUser => $user)), 'api');

        // the realtime API voter requires its right on this mark, and only on this one
        self::assertTrue($token->getAttribute(TokenAuthenticator::API_TOKEN_ATTRIBUTE));
        self::assertFalse($token->hasAttribute(SessionAuthenticator::SESSION_ATTRIBUTE));
    }
}
