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

namespace App\Shared\Infrastructure\Proxy;

use App\Shared\Domain\Logging\Attribute\Sensitive;

final readonly class ProxyUrl
{
    private const PROTOCOLS = ['http', 'https', 'socks4', 'socks4a', 'socks5', 'socks5h'];

    /** An optional user, a host name or an IPv6 address, an optional port and path. */
    private const ADDRESS = '~^(?:[^/\s@[:cntrl:]]*@)?(?:[\p{L}\p{M}\p{N}._-]+|\[[0-9a-f:.]+\])(?::(\d{1,5}))?(?:/[^\s@[:cntrl:]]*)?$~iuD';

    /**
     * @param string $value protocol://[user:password@]host[:port]
     * @param bool $vaultPasswordSkipped whether the proxy credentials were left out because
     *                                   the password is stored in the vault
     */
    public function __construct(
        #[Sensitive]
        public string $value,
        public bool $vaultPasswordSkipped = false,
    ) {
    }

    /**
     * Build a proxy URL (protocol://[user:password@]host[:port]) from the
     * proxy entries of the legacy `options` table, as configured under
     * Administration > Parameters > Centreon UI.
     *
     * @param array<string, string|null> $options
     */
    public static function fromOptions(array $options): ?self
    {
        $url = trim((string) ($options['proxy_url'] ?? ''));
        if ($url === '') {
            return null;
        }

        $protocol = 'http';
        if (preg_match('~^([a-z][a-z0-9+.-]*)://(.+)$~i', $url, $matches) === 1) {
            $protocol = mb_strtolower($matches[1]);
            $url = $matches[2];
        }

        $credentials = '';
        $user = trim((string) ($options['proxy_user'] ?? ''));
        $password = (string) ($options['proxy_password'] ?? '');
        // vault-stored proxy passwords can not be resolved in this container
        // yet: use the proxy without authentication rather than sending the
        // vault path as a password
        $vaultPasswordSkipped = $user !== '' && str_starts_with($password, 'secret::');
        if ($user !== '' && ! $vaultPasswordSkipped) {
            $credentials = rawurlencode($user);
            if ($password !== '') {
                $credentials .= ':' . rawurlencode($password);
            }
            $credentials .= '@';
            // Those of the settings win over the ones the address holds: it can not carry both
            $url = self::withoutCredentials($url);
        }

        $port = trim((string) ($options['proxy_port'] ?? ''));
        $portSuffix = $port !== '' ? ':' . (int) $port : '';

        // The HTTP client quotes the whole address when it refuses it: it is given no credentials to quote
        if (! self::isUsable($protocol, $url . $portSuffix)) {
            $credentials = '';
            $url = self::withoutCredentials($url);
        }

        return new self("{$protocol}://{$credentials}{$url}{$portSuffix}", $vaultPasswordSkipped);
    }

    private static function withoutCredentials(string $address): string
    {
        return (string) preg_replace('~^.*@~s', '', $address);
    }

    private static function isUsable(string $protocol, string $address): bool
    {
        return \in_array($protocol, self::PROTOCOLS, true)
            && preg_match(self::ADDRESS, $address, $matches) === 1
            && (! isset($matches[1]) || ((int) $matches[1] >= 1 && (int) $matches[1] <= 65535));
    }
}
