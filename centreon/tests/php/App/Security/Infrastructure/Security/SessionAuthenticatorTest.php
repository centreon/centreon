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
use App\Security\Infrastructure\Idp\IdpFactory;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Security\Infrastructure\Security\SessionAuthenticator;
use App\Security\Infrastructure\Security\TokenAuthenticator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class SessionAuthenticatorTest extends TestCase
{
    private SessionAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->authenticator = new SessionAuthenticator(
            self::createStub(CredentialRepository::class),
            new IdpFactory(new ServiceLocator([])),
            self::createStub(TokenRepository::class),
        );
    }

    public function testItSupportsACallCarryingASessionCookie(): void
    {
        self::assertTrue($this->authenticator->supports($this->requestWithSession()));
    }

    public function testItLeavesACallCarryingATokenToTheTokenAuthenticatorEvenWithASessionCookie(): void
    {
        $request = $this->requestWithSession();
        $request->headers->set('X-AUTH-TOKEN', 'a-token');

        self::assertFalse($this->authenticator->supports($request));
    }

    public function testItLeavesACallWithoutCookie(): void
    {
        $request = $this->requestWithSession();
        $request->headers->remove('Cookie');

        self::assertFalse($this->authenticator->supports($request));
    }

    public function testItLeavesACallCarryingAnEmptyTokenToTheTokenAuthenticator(): void
    {
        $request = $this->requestWithSession();
        // the token authenticator refuses it: falling back to the session would hide that refusal
        $request->headers->set('X-AUTH-TOKEN', '');

        self::assertFalse($this->authenticator->supports($request));
    }

    public function testItMarksTheAuthenticationAsTheWebInterfaceOne(): void
    {
        $user = new CredentialUser(new Credential(new CredentialIdentifier('jdoe'), new UserId(42), active: true));

        $token = $this->authenticator->createToken(new SelfValidatingPassport(new UserBadge('jdoe', static fn (): CredentialUser => $user)), 'api');

        self::assertTrue($token->getAttribute(SessionAuthenticator::SESSION_ATTRIBUTE));
        self::assertFalse($token->hasAttribute(TokenAuthenticator::API_TOKEN_ATTRIBUTE));
    }

    private function requestWithSession(): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->setId('a-session-id');

        $request = new Request(server: ['HTTP_COOKIE' => 'MOCKSESSID=a-session-id']);
        $request->setSession($session);

        return $request;
    }
}
