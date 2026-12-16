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

namespace Tests\Core\User\Double;

use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Menu\Model\Page;

/**
 * A user holding its administrator flag, roles and topology roles in memory.
 */
final class FakeContact implements ContactInterface
{
    private bool $allowedToReachWeb = true;

    private ?Page $defaultPage = null;

    private bool $usingDeprecatedPages = false;

    private bool $usingDeprecatedCustomViews = false;

    private bool $accessToApiConfiguration = false;

    private bool $accessToApiRealTime = false;

    /**
     * @param list<string> $roles
     * @param list<string> $topologyRoles
     */
    public function __construct(
        private bool $admin = false,
        private array $roles = [],
        private array $topologyRoles = [],
        private int $id = 1,
    ) {
    }

    public function getTimezoneId(): int
    {
        return 0;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function isActive(): bool
    {
        return true;
    }

    public function isAllowedToReachWeb(): bool
    {
        return $this->allowedToReachWeb;
    }

    public function setAllowedToReachWeb(bool $isAllowed): static
    {
        $this->allowedToReachWeb = $isAllowed;

        return $this;
    }

    public function getName(): string
    {
        return 'user';
    }

    public function getAlias(): string
    {
        return 'user';
    }

    public function getLang(): string
    {
        return 'en_US';
    }

    public function getEmail(): string
    {
        return 'user@example.com';
    }

    public function getTemplateId(): ?int
    {
        return null;
    }

    public function getToken(): ?string
    {
        return null;
    }

    public function getEncodedPassword(): ?string
    {
        return null;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function setRoles(array $roles): self
    {
        $this->roles = array_values($roles);

        return $this;
    }

    public function getTopologyRules(): array
    {
        return $this->topologyRoles;
    }

    public function setTopologyRules(array $topologyRoles): self
    {
        $this->topologyRoles = array_values($topologyRoles);

        return $this;
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    public function hasTopologyRole(string $role): bool
    {
        return in_array($role, $this->topologyRoles, true);
    }

    public function getTimezone(): \DateTimeZone
    {
        return new \DateTimeZone('UTC');
    }

    public function getLocale(): ?string
    {
        return null;
    }

    public function getDefaultPage(): ?Page
    {
        return $this->defaultPage;
    }

    public function setDefaultPage(?Page $defaultPage): static
    {
        $this->defaultPage = $defaultPage;

        return $this;
    }

    public function isUsingDeprecatedPages(): bool
    {
        return $this->usingDeprecatedPages;
    }

    public function setUseDeprecatedPages(bool $useDeprecatedPages): static
    {
        $this->usingDeprecatedPages = $useDeprecatedPages;

        return $this;
    }

    public function isUsingDeprecatedCustomViews(): bool
    {
        return $this->usingDeprecatedCustomViews;
    }

    public function setUseDeprecatedCustomViews(bool $useDeprecatedCustomViews): static
    {
        $this->usingDeprecatedCustomViews = $useDeprecatedCustomViews;

        return $this;
    }

    public function hasAccessToApiConfiguration(): bool
    {
        return $this->accessToApiConfiguration;
    }

    public function setAccessToApiConfiguration(bool $hasAccessToApiConfiguration): static
    {
        $this->accessToApiConfiguration = $hasAccessToApiConfiguration;

        return $this;
    }

    public function hasAccessToApiRealTime(): bool
    {
        return $this->accessToApiRealTime;
    }

    public function setAccessToApiRealTime(bool $hasAccessToApiRealTime): static
    {
        $this->accessToApiRealTime = $hasAccessToApiRealTime;

        return $this;
    }

    public function getTheme(): ?string
    {
        return null;
    }

    public function getUserInterfaceDensity(): ?string
    {
        return null;
    }

    public function getFormatDate(): string
    {
        return 'Y-m-d';
    }
}
