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

namespace Tests\Core\Infrastructure\RealTime\Hypermedia;

use Centreon\Domain\Contact\Contact;
use Core\Infrastructure\RealTime\Hypermedia\HostHypermediaProvider;
use Core\Infrastructure\RealTime\Hypermedia\ServiceHypermediaProvider;
use Core\Infrastructure\RealTime\Hypermedia\UriGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The link of a resource to its availability report: the React pages of Reporting > Availability.
 */
final class ReportingUriTest extends TestCase
{
    public function testAHostLinksToItsReport(): void
    {
        $provider = new HostHypermediaProvider($this->contact(Contact::ROLE_REPORTING_AVAILABILITY_HOSTS), $this->uriGenerator());

        self::assertSame('/centreon/reporting/availability/hosts?host=14', $provider->createForReporting(['hostId' => 14]));
    }

    public function testAServiceLinksToItsReport(): void
    {
        $provider = new ServiceHypermediaProvider($this->contact(Contact::ROLE_REPORTING_AVAILABILITY_SERVICES), $this->uriGenerator());

        self::assertSame(
            '/centreon/reporting/availability/services?host=14&service=26',
            $provider->createForReporting(['hostId' => 14, 'serviceId' => 26]),
        );
    }

    public function testThereIsNoLinkWithoutTheReportPage(): void
    {
        self::assertNull((new HostHypermediaProvider($this->contact(), $this->uriGenerator()))->createForReporting(['hostId' => 14]));
        self::assertNull(
            (new ServiceHypermediaProvider($this->contact(Contact::ROLE_REPORTING_AVAILABILITY_HOSTS), $this->uriGenerator()))
                ->createForReporting(['hostId' => 14, 'serviceId' => 26]),
        );
    }

    private function contact(string ...$roles): Contact
    {
        $contact = (new Contact())->setAdmin(false);
        foreach ($roles as $role) {
            $contact->addTopologyRule($role);
        }

        return $contact;
    }

    /**
     * As in a request to the API of a platform served under /centreon.
     */
    private function uriGenerator(): UriGenerator
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/centreon/api/latest/monitoring/resources'));

        $uriGenerator = new UriGenerator(new class () implements UrlGeneratorInterface {
            private RequestContext $context;

            public function __construct()
            {
                $this->context = new RequestContext();
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return $name;
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }
        });
        $uriGenerator->setHttpServerBag($requestStack);

        return $uriGenerator;
    }
}
