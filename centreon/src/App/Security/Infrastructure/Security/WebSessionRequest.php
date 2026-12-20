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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tells a request of the web interface, authenticated by its session cookie, from one authenticated by an API
 * token. The firewall tries the token first, then the cookie: a request carrying a token is never taken as one of
 * the web interface, even with a session cookie too.
 */
final readonly class WebSessionRequest
{
    public const TOKEN_HEADER = 'X-AUTH-TOKEN';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function isCurrent(): bool
    {
        $request = $this->requestStack->getMainRequest();

        return $request instanceof Request && ! $request->headers->has(self::TOKEN_HEADER);
    }
}
