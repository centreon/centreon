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

use App\Security\Infrastructure\Security\WebSessionRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class WebSessionRequestTest extends TestCase
{
    public function testARequestWithoutApiTokenIsOneOfTheWebInterface(): void
    {
        self::assertTrue($this->guard(Request::create('/api/administration/sessions', server: ['HTTP_COOKIE' => 'PHPSESSID=abc']))->isCurrent());
    }

    public function testARequestWithAnApiTokenIsNot(): void
    {
        self::assertFalse($this->guard(Request::create('/api/administration/sessions', server: ['HTTP_X_AUTH_TOKEN' => 'abc']))->isCurrent());
    }

    public function testARequestWithAnApiTokenAndASessionCookieIsNot(): void
    {
        self::assertFalse($this->guard(Request::create('/api/administration/sessions', server: [
            'HTTP_COOKIE' => 'PHPSESSID=abc',
            'HTTP_X_AUTH_TOKEN' => 'def',
        ]))->isCurrent());
    }

    public function testTheHeaderNameIsCaseInsensitive(): void
    {
        $request = Request::create('/api/administration/sessions');
        $request->headers->set('x-auth-token', 'abc');

        self::assertFalse($this->guard($request)->isCurrent());
    }

    public function testNoRequestIsNot(): void
    {
        self::assertFalse((new WebSessionRequest(new RequestStack()))->isCurrent());
    }

    private function guard(Request $request): WebSessionRequest
    {
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new WebSessionRequest($requestStack);
    }
}
