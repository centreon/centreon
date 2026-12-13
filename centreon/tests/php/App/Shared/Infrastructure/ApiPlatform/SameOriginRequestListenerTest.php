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

namespace Tests\App\Shared\Infrastructure\ApiPlatform;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use App\Shared\Infrastructure\ApiPlatform\SameOriginRequestListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SameOriginRequestListenerTest extends TestCase
{
    private SameOriginRequestListener $listener;

    protected function setUp(): void
    {
        $this->listener = new SameOriginRequestListener(new class () implements ResourceMetadataCollectionFactoryInterface {
            public function create(string $resourceClass): ResourceMetadataCollection
            {
                return new ResourceMetadataCollection($resourceClass, [
                    (new ApiResource())->withOperations(new Operations([
                        'guarded' => new Post(name: 'guarded', extraProperties: [SameOriginRequestListener::EXTRA_PROPERTY => true]),
                        'open' => new Post(name: 'open'),
                    ])),
                ]);
            }
        });
    }

    public function testAGuardedOperationWithTheHeaderGoesThrough(): void
    {
        $this->listen($this->request('guarded', SameOriginRequestListener::HEADER_VALUE));

        self::addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideMissingHeaders(): iterable
    {
        yield 'no header' => [null];

        yield 'another value' => ['fetch'];
    }

    #[DataProvider('provideMissingHeaders')]
    public function testAGuardedOperationWithoutTheHeaderIsRefused(?string $header): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('This request must be sent with the "X-Requested-With: XMLHttpRequest" header.');

        $this->listen($this->request('guarded', $header));
    }

    public function testAnOperationThatDoesNotOptInIsLeftAlone(): void
    {
        $this->listen($this->request('open', null));

        self::addToAssertionCount(1);
    }

    public function testARequestOutsideApiPlatformIsLeftAlone(): void
    {
        $this->listen(new Request());

        self::addToAssertionCount(1);
    }

    private function request(string $operation, ?string $header): Request
    {
        $request = new Request();
        $request->attributes->set('_api_resource_class', \stdClass::class);
        $request->attributes->set('_api_operation_name', $operation);
        if ($header !== null) {
            $request->headers->set(SameOriginRequestListener::HEADER, $header);
        }

        return $request;
    }

    private function listen(Request $request): void
    {
        $kernel = new class () implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
        ($this->listener)(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
