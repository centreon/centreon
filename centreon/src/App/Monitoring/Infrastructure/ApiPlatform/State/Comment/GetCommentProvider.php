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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Monitoring\Domain\Exception\CommentNotFoundException;
use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Repository\CommentRepository;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\Comment\CommentResource;
use App\Security\Infrastructure\Security\CredentialUser;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Also loads the comment a delete targets, so that its voter decides on the kind of resource commented.
 *
 * @implements ProviderInterface<CommentResource>
 */
final readonly class GetCommentProvider implements ProviderInterface
{
    /**
     * @param TransformerInterface<Comment, CommentResource> $transformer
     */
    public function __construct(
        #[Autowire(service: CommentResourceTransformer::class)]
        private TransformerInterface $transformer,
        private CommentRepository $repository,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CommentResource
    {
        Assert::integer($uriVariables['id'] ?? null);
        $id = new CommentId($uriVariables['id']);

        $credentialUser = $this->security->getUser();
        Assert::isInstanceOf($credentialUser, CredentialUser::class);

        $comment = $this->repository->findOne($id, $credentialUser->credential->actingUser());
        if (! $comment instanceof Comment) {
            throw new CommentNotFoundException($id);
        }

        return $this->transformer->transform($comment);
    }
}
