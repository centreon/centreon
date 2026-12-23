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

namespace Tests\App\Shared\Infrastructure\Proxy;

use App\Shared\Infrastructure\Proxy\ProxyUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProxyUrlTest extends TestCase
{
    public function testNoProxyConfigured(): void
    {
        self::assertNull(ProxyUrl::fromOptions([]));
        self::assertNull(ProxyUrl::fromOptions(['proxy_url' => null]));
        self::assertNull(ProxyUrl::fromOptions(['proxy_url' => '  ']));
    }

    public function testPlainProxy(): void
    {
        self::assertSame(
            'http://proxy.internal',
            ProxyUrl::fromOptions(['proxy_url' => 'proxy.internal'])?->value
        );
    }

    public function testProxyWithPort(): void
    {
        self::assertSame(
            'http://proxy.internal:3128',
            ProxyUrl::fromOptions(['proxy_url' => 'proxy.internal', 'proxy_port' => '3128'])?->value
        );
    }

    public function testProtocolOfTheUrlIsKept(): void
    {
        self::assertSame(
            'https://proxy.internal:3128',
            ProxyUrl::fromOptions(['proxy_url' => 'https://proxy.internal', 'proxy_port' => '3128'])?->value
        );
    }

    public function testASocksProxyKeepsItsProtocolAndItsCredentials(): void
    {
        self::assertSame(
            'socks5h://user:pass@proxy.internal:1080',
            ProxyUrl::fromOptions([
                'proxy_url' => 'SOCKS5h://proxy.internal',
                'proxy_port' => '1080',
                'proxy_user' => 'user',
                'proxy_password' => 'pass',
            ])?->value
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCredentialsOfAnAddress(): iterable
    {
        yield 'user and password' => ['admin:secret', 'admin:secret'];

        yield 'user alone' => ['admin', 'admin'];

        yield 'password to encode' => ['admin:pa#s?s/@:1', 'admin:pa%23s%3Fs%2F%40%3A1'];

        yield 'password already encoded' => ['admin:pa%23ss', 'admin:pa%23ss'];
    }

    #[DataProvider('provideCredentialsOfAnAddress')]
    public function testTheCredentialsOfTheAddressAreKeptWhenTheSettingsHoldNone(string $written, string $sent): void
    {
        self::assertSame(
            "http://{$sent}@proxy.internal:3128",
            ProxyUrl::fromOptions(['proxy_url' => "http://{$written}@proxy.internal", 'proxy_port' => '3128'])?->value
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideRefusedAddresses(): iterable
    {
        yield 'unknown protocol' => ['ftp://proxy.internal', '3128', 'ftp://proxy.internal:3128'];

        yield 'space in the host' => ['bad host', '3128', 'http://bad host:3128'];

        yield 'port too large' => ['proxy.internal', '99999', 'http://proxy.internal:99999'];

        yield 'port that is no number' => ['proxy.internal', 'none', 'http://proxy.internal:0'];

        yield 'port too large in the address, a good one in the settings' => ['proxy.internal:99999', '3128', 'http://proxy.internal:99999'];

        yield 'IPv6 address without brackets' => ['2001:db8::1', '3128', 'http://2001:db8::1:3128'];

        yield 'IPv6 address without brackets, ending with colons' => ['fe80::', '3128', 'http://fe80:::3128'];

        yield 'protocol typed twice' => ['http://HTTP://proxy.internal:8080', '3128', 'http://HTTP:3128'];

        yield 'protocol with a slash missing' => ['http:/proxy.internal', '3128', 'http://http:3128'];

        yield 'dots alone' => ['..', '3128', 'http://..:3128'];

        yield 'IPv6 address with an empty zone' => ['[::1%]', '3128', 'http://[::1%]:3128'];

        yield 'IPv6 address with an empty encoded zone' => ['[::1%25]', '3128', 'http://[::1%25]:3128'];

        yield 'IPv6 address with a zone too long' => ['[::1%25abcdefghijklmnop]', '3128', 'http://[::1%25abcdefghijklmnop]:3128'];

        yield 'IPv6 address with a zone read as an encoded character' => ['[::1%aa]', '3128', 'http://[::1%aa]:3128'];

        yield 'digit of another script in the port' => ['proxy.internal:1١', '', 'http://proxy.internal:1١'];

        yield 'wrong IPv6 address' => ['[1:2:3]', '3128', 'http://[1:2:3]:3128'];

        yield 'credentials in the address itself' => ['http://admin:pass@bad host', '', 'http://bad host'];
    }

    #[DataProvider('provideRefusedAddresses')]
    public function testAnAddressTheHttpClientRefusesHoldsNoCredentials(string $url, string $port, string $expected): void
    {
        self::assertSame($expected, ProxyUrl::fromOptions([
            'proxy_url' => $url,
            'proxy_port' => $port,
            'proxy_user' => 'user',
            'proxy_password' => 'pass',
        ])?->value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAcceptedAddresses(): iterable
    {
        yield 'IPv4 address' => ['192.0.2.1', 'http://user:pass@192.0.2.1:3128'];

        yield 'IPv6 address' => ['[2001:db8::1]', 'http://user:pass@[2001:db8::1]:3128'];

        yield 'IPv6 address with a zone' => ['[fe80::1%25eth0]', 'http://user:pass@[fe80::1%25eth0]:3128'];

        yield 'IPv6 address with a bare zone' => ['[fe80::1%eth0]', 'http://user:pass@[fe80::1%eth0]:3128'];

        yield 'port in the address too' => ['proxy.internal:8080', 'http://user:pass@proxy.internal:8080'];

        yield 'port in the address too, with a trailing slash' => ['http://proxy.internal:8080/', 'http://user:pass@proxy.internal:8080'];

        yield 'port after an IPv6 address too' => ['[2001:db8::1]:8080', 'http://user:pass@[2001:db8::1]:8080'];

        yield 'trailing slash' => ['http://proxy.internal/', 'http://user:pass@proxy.internal:3128'];

        yield 'colon without a port' => ['proxy.internal:', 'http://user:pass@proxy.internal:3128'];

        yield 'colon without a port, with a trailing slash' => ['http://proxy.internal:/', 'http://user:pass@proxy.internal:3128'];

        yield 'host starting with the name of a protocol' => ['http.internal', 'http://user:pass@http.internal:3128'];

        yield 'path and query' => ['http://proxy.internal/path?x=1#y', 'http://user:pass@proxy.internal:3128'];

        yield 'credentials in the address too' => ['http://admin:secret@proxy.internal', 'http://user:pass@proxy.internal:3128'];

        yield 'host with an underscore' => ['my_proxy', 'http://user:pass@my_proxy:3128'];

        yield 'international name' => ['http://próxy.example', 'http://user:pass@próxy.example:3128'];
    }

    #[DataProvider('provideAcceptedAddresses')]
    public function testAnAddressTheHttpClientAcceptsKeepsItsCredentials(string $url, string $expected): void
    {
        self::assertSame($expected, ProxyUrl::fromOptions([
            'proxy_url' => $url,
            'proxy_port' => '3128',
            'proxy_user' => 'user',
            'proxy_password' => 'pass',
        ])?->value);
    }

    public function testCredentialsAreUrlEncoded(): void
    {
        self::assertSame(
            'http://user%40corp:p%40ss%3Aword@proxy.internal:3128',
            ProxyUrl::fromOptions([
                'proxy_url' => 'proxy.internal',
                'proxy_port' => '3128',
                'proxy_user' => 'user@corp',
                'proxy_password' => 'p@ss:word',
            ])?->value
        );
    }

    public function testUserWithoutPassword(): void
    {
        self::assertSame(
            'http://user@proxy.internal',
            ProxyUrl::fromOptions(['proxy_url' => 'proxy.internal', 'proxy_user' => 'user'])?->value
        );
    }

    public function testVaultStoredPasswordSkipsCredentials(): void
    {
        self::assertSame(
            'http://proxy.internal',
            ProxyUrl::fromOptions([
                'proxy_url' => 'proxy.internal',
                'proxy_user' => 'user',
                'proxy_password' => 'secret::hashicorp_vault::configuration/proxy::password',
            ])?->value
        );
    }

    public function testTheCredentialsOfTheAddressReplaceAVaultPassword(): void
    {
        $proxyUrl = ProxyUrl::fromOptions([
            'proxy_url' => 'http://admin:secret@proxy.internal',
            'proxy_user' => 'user',
            'proxy_password' => 'secret::hashicorp_vault::configuration/proxy::password',
        ]);

        self::assertNotNull($proxyUrl);
        self::assertSame('http://admin:secret@proxy.internal', $proxyUrl->value);
        self::assertFalse($proxyUrl->vaultPasswordSkipped);
    }

    public function testASkippedVaultPasswordIsReported(): void
    {
        $vaultPassword = ProxyUrl::fromOptions([
            'proxy_url' => 'proxy.internal',
            'proxy_user' => 'user',
            'proxy_password' => 'secret::hashicorp_vault::configuration/proxy::password',
        ]);
        $plainPassword = ProxyUrl::fromOptions([
            'proxy_url' => 'proxy.internal',
            'proxy_user' => 'user',
            'proxy_password' => 'pass',
        ]);

        self::assertTrue($vaultPassword?->vaultPasswordSkipped);
        self::assertFalse($plainPassword?->vaultPasswordSkipped);
    }
}
