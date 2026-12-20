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

namespace Tests\Core\Media\Infrastructure\API\Voters;

use Centreon\Domain\Contact\Contact;
use Core\Media\Infrastructure\API\Voters\MediaVoters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The media API writes follow the Administration > Images menu in read and write mode, since the menu moved out
 * of Administration > Parameters.
 */
final class MediaVotersTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWrites(): iterable
    {
        yield 'create' => [MediaVoters::CREATE_MEDIA];

        yield 'update' => [MediaVoters::UPDATE_MEDIA];

        yield 'delete' => [MediaVoters::DELETE_MEDIA];
    }

    #[DataProvider('provideWrites')]
    public function testTheImagesMenuInReadAndWriteModeGrantsTheWrite(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($attribute, Contact::ROLE_ADMINISTRATION_IMAGES_RW));
    }

    #[DataProvider('provideWrites')]
    public function testTheImagesMenuReadOnlyDeniesTheWrite(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($attribute, Contact::ROLE_ADMINISTRATION_IMAGES_R));
    }

    #[DataProvider('provideWrites')]
    public function testTheRoleOfTheFormerMenuLocationDeniesTheWrite(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($attribute, 'ROLE_ADMINISTRATION_PARAMETERS_IMAGES_RW'));
    }

    #[DataProvider('provideWrites')]
    public function testTheDeprecatedConstantOfTheFormerMenuLocationNamesTheNewRole(string $attribute): void
    {
        // read by name: the constant is deprecated
        $role = constant(Contact::class . '::ROLE_ADMINISTRATION_PARAMETERS_IMAGES_RW');
        self::assertIsString($role);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($attribute, $role));
    }

    public function testItAbstainsOnOtherAttributes(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote('view_media', Contact::ROLE_ADMINISTRATION_IMAGES_RW));
    }

    private function vote(string $attribute, string $topologyRole): int
    {
        $contact = (new Contact())->setId(12)->setAlias('editor')->setAdmin(false);
        $contact->addTopologyRule($topologyRole);

        return (new MediaVoters())->vote(new UsernamePasswordToken($contact, 'main', []), null, [$attribute]);
    }
}
