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

    /** A host name, with a letter or a digit at least, or an IPv6 address and its zone, then an optional port. */
    private const ADDRESS = '~^(?:[._-]*[\p{L}\p{N}][\p{L}\p{M}\p{N}._-]*|\[([0-9a-f:.]+)(?:%(?:25|(?![0-9a-f]{2}))[a-z0-9._-]{1,15})?\])(?::([0-9]{1,5}))?$~iuD';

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

        // The user and password the address itself may hold: those of the settings win over them
        $credentials = '';
        $separator = mb_strrpos($url, '@');
        if ($separator !== false) {
            [$user, $password] = [...explode(':', mb_substr($url, 0, $separator), 2), ''];
            $credentials = self::credentials(rawurldecode($user), rawurldecode($password));
            $url = mb_substr($url, $separator + 1);
        }
        // A path, or a colon without a port, means nothing to an HTTP proxy and would hide the port added after it
        $url = (string) preg_replace(['~[/?#].*$~s', '~(?<!:):$~D'], '', $url);

        $user = trim((string) ($options['proxy_user'] ?? ''));
        $password = (string) ($options['proxy_password'] ?? '');
        // vault-stored proxy passwords can not be resolved in this container
        // yet: keep the credentials of the address, if any, rather than
        // sending the vault path as a password
        $isVaultPassword = str_starts_with($password, 'secret::');
        if ($user !== '' && ! $isVaultPassword) {
            $credentials = self::credentials($user, $password);
        }
        $vaultPasswordSkipped = $user !== '' && $isVaultPassword && $credentials === '';

        $port = trim((string) ($options['proxy_port'] ?? ''));
        // The port of the address wins over the one of the settings
        $hasPort = preg_match('~(?:^[^:]+|\]):\d+$~', $url) === 1;
        $portSuffix = $port !== '' && ! $hasPort ? ':' . (int) $port : '';

        // The HTTP client quotes the whole address when it refuses it: it is given no credentials to quote
        if (! self::isUsable($protocol, $url . $portSuffix)) {
            $credentials = '';
        }

        return new self("{$protocol}://{$credentials}{$url}{$portSuffix}", $vaultPasswordSkipped);
    }

    private static function credentials(string $user, #[\SensitiveParameter] string $password): string
    {
        return rawurlencode($user) . ($password !== '' ? ':' . rawurlencode($password) : '') . '@';
    }

    private static function isUsable(string $protocol, string $address): bool
    {
        if (! \in_array($protocol, self::PROTOCOLS, true) || preg_match(self::ADDRESS, $address, $matches) !== 1) {
            return false;
        }
        // What is left of a protocol typed twice, or with a slash missing: not a host to send the credentials to
        if (\in_array(mb_strtolower(explode(':', $address, 2)[0]), self::PROTOCOLS, true)) {
            return false;
        }
        $ipv6 = $matches[1] ?? '';
        $port = $matches[2] ?? '';

        return ($ipv6 === '' || filter_var($ipv6, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) !== false)
            && ($port === '' || ((int) $port >= 1 && (int) $port <= 65535));
    }
}
