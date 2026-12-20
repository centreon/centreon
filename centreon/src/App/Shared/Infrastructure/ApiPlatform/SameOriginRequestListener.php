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

namespace App\Shared\Infrastructure\ApiPlatform;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Refuses a write that a page of another site could send with the user's session cookie: a multipart form or a
 * body-less POST needs no CORS preflight, unlike a JSON body. An operation opts in with
 * `extraProperties: [SameOriginRequestListener::EXTRA_PROPERTY => true]`, and its callers send the
 * `X-Requested-With: XMLHttpRequest` header, which a cross-site form cannot set.
 */
#[AsEventListener(priority: 4)]
final readonly class SameOriginRequestListener
{
    public const EXTRA_PROPERTY = 'same_origin_request';
    public const HEADER = 'X-Requested-With';
    public const HEADER_VALUE = 'XMLHttpRequest';

    public function __construct(
        private ResourceMetadataCollectionFactoryInterface $resourceMetadataFactory,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $resourceClass = $request->attributes->get('_api_resource_class');
        $operationName = $request->attributes->get('_api_operation_name');
        if (! is_string($resourceClass) || ! is_string($operationName)) {
            return;
        }

        $operation = $this->resourceMetadataFactory->create($resourceClass)->getOperation($operationName);
        if (($operation->getExtraProperties()[self::EXTRA_PROPERTY] ?? false) !== true) {
            return;
        }

        if ($request->headers->get(self::HEADER) !== self::HEADER_VALUE) {
            throw new AccessDeniedHttpException(sprintf('This request must be sent with the "%s: %s" header.', self::HEADER, self::HEADER_VALUE));
        }
    }
}
