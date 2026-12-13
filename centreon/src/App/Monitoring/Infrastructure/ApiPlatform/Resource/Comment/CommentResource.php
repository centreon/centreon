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

namespace App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Monitoring\Domain\Security\CommentActionEnum;
use App\Monitoring\Domain\Security\CommentPermissionEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\HostChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\MonitoredResource\ServiceChoiceOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\AddCommentsProcessor;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\DeleteCommentProcessor;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\GetCommentProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\Comment\ListCommentsProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource\ListHostChoicesProvider;
use App\Monitoring\Infrastructure\ApiPlatform\State\MonitoredResource\ListServiceChoicesProvider;
use App\Security\Domain\Security\ApiAccessPermissionEnum;

/**
 * The comments the engines hold on hosts and services. Adding and deleting are asynchronous: the request answers
 * 202 once the engines are asked, and the change shows in the listing once the broker has stored it.
 *
 * Every operation is a realtime one: called with an API token, it also needs the contact's "Reach API Realtime"
 * right, see RealtimeApiAccessVoter.
 */
#[ApiResource(
    shortName: 'Comment',
    operations: [
        new GetCollection(
            uriTemplate: '/monitoring/comments',
            provider: ListCommentsProvider::class,
            itemUriTemplate: '/monitoring/comments/{id}',
            openapi: new Model\Operation(
                summary: 'List the active comments',
                description: 'Only the comments on the hosts and services the user may see are listed. Default sort: most recent first.',
                responses: [
                    400 => new Model\Response('Invalid filter, sort or pagination parameter'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to list comments. ' . self::REALTIME_API_NOTE),
                ],
                parameters: [
                    new Model\Parameter('search', 'query', 'Plain text: keeps the comments whose host name, service name, author or text contains it', schema: ['type' => 'string']),
                    new Model\Parameter('host_name[lk]', 'query', 'Keeps the comments whose host name contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('service_name[lk]', 'query', 'Keeps the comments whose service name contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('author[lk]', 'query', 'Keeps the comments whose author contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('text[lk]', 'query', 'Keeps the comments whose text contains the value', schema: ['type' => 'string']),
                    new Model\Parameter('type', 'query', 'Keeps the comments on hosts or on services', schema: ['type' => 'string', 'enum' => ['host', 'service']]),
                    new Model\Parameter('persistent', 'query', 'Keeps the persistent (true) or the non-persistent (false) comments', schema: ['type' => 'boolean']),
                    new Model\Parameter('sort[entry_time]', 'query', 'Sort by entry time', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[host_name]', 'query', 'Sort by host name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[service_name]', 'query', 'Sort by service name', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                    new Model\Parameter('sort[author]', 'query', 'Sort by author', schema: ['type' => 'string', 'enum' => ['asc', 'desc']]),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and (
                    is_granted("' . CommentPermissionEnum::CanRead->value . '") or
                    is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '")
                )',
            securityMessage: 'You are not allowed to list comments',
        ),
        // The comment form's selectors, kept out of the OpenAPI documentation: no stability guarantee.
        new GetCollection(
            uriTemplate: '/monitoring/comments/hosts',
            description: 'Forbidden without the right to comment hosts. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: HostChoiceOutput::class,
            provider: ListHostChoicesProvider::class,
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . CommentPermissionEnum::CanCommentHosts->value . '")',
            securityMessage: 'You are not allowed to comment hosts',
        ),
        new GetCollection(
            uriTemplate: '/monitoring/comments/services',
            description: 'Forbidden without the right to comment services. ' . self::REALTIME_API_NOTE,
            openapi: false,
            output: ServiceChoiceOutput::class,
            provider: ListServiceChoicesProvider::class,
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '") and
                is_granted("' . CommentPermissionEnum::CanCommentServices->value . '")',
            securityMessage: 'You are not allowed to comment services',
        ),
        new Get(
            uriTemplate: '/monitoring/comments/{id}',
            requirements: ['id' => self::ID_REQUIREMENT],
            provider: GetCommentProvider::class,
            openapi: new Model\Operation(
                summary: 'Get an active comment',
                responses: [
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to view comments. ' . self::REALTIME_API_NOTE),
                    404 => new Model\Response('Comment not found'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and (
                    is_granted("' . CommentPermissionEnum::CanRead->value . '") or
                    is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '")
                )',
            securityMessage: 'You are not allowed to view comments',
        ),
        new Post(
            uriTemplate: '/monitoring/comments',
            status: 202,
            input: AddCommentsInput::class,
            output: false,
            processor: AddCommentsProcessor::class,
            openapi: new Model\Operation(
                summary: 'Add a comment to hosts and services',
                description: 'The same comment is added to every resource, or to none when one of them is unknown or not accessible.',
                responses: [
                    202 => new Model\Response('The engines were asked to add the comments'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to add comments, or to comment these resources. ' . self::REALTIME_API_NOTE),
                    422 => new Model\Response('Invalid input'),
                    503 => new Model\Response('The commands could not be handed to the engines'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to add comments',
            securityPostValidation: 'is_granted("' . CommentActionEnum::Add->value . '", object)',
            securityPostValidationMessage: 'You are not allowed to comment these resources',
        ),
        new Delete(
            uriTemplate: '/monitoring/comments/{id}',
            requirements: ['id' => self::ID_REQUIREMENT],
            status: 202,
            output: false,
            provider: GetCommentProvider::class,
            processor: DeleteCommentProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete an active comment',
                responses: [
                    202 => new Model\Response('The engine was asked to delete the comment'),
                    401 => new Model\Response('Authentication required'),
                    403 => new Model\Response('You are not allowed to delete comments, or this comment. ' . self::REALTIME_API_NOTE),
                    404 => new Model\Response('Comment not found'),
                    503 => new Model\Response('The command could not be handed to the engine'),
                ],
            ),
            security: '
                is_granted("' . ApiAccessPermissionEnum::CanReachRealtimeApi->value . '") and
                is_granted("' . CommentPermissionEnum::CanReadAndWrite->value . '")',
            securityMessage: 'You are not allowed to delete comments',
            securityPostValidation: 'is_granted("' . CommentActionEnum::Delete->value . '", object)',
            securityPostValidationMessage: 'You are not allowed to delete this comment',
        ),
    ],
)]
final class CommentResource
{
    /** Why a caller holding the rights of an operation may still be refused it. */
    public const REALTIME_API_NOTE = 'With an API token, the contact also needs the "Reach API Realtime" right.';

    // At most 18 digits, so that every id the route takes fits in an int: a longer one is not found.
    public const ID_REQUIREMENT = '[1-9]\d{0,17}';

    /**
     * @param 'host'|'service' $resourceType
     * @param string|null $text as stored: render it as plain text, never as HTML
     * @param 'user'|'downtime'|'flapping'|'acknowledgement'|null $entryType what wrote the comment
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $resourceType,
        public CommentHostOutput $host,
        public ?CommentServiceOutput $service,
        public ?string $author,
        public ?string $text,
        public \DateTimeImmutable $entryTime,
        public bool $persistent,
        public ?string $entryType,
    ) {
    }
}
