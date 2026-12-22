# Permissions — src/App

How a `src/App` API operation decides whether the user may call it. Which resources the user then sees is a separate question, answered by the access scope of [ADR-0015](../adr/0015-apip-scope-resource-access-with-acting-user-and-access-scope.md).

## Rules

- Every write operation declares a `security` or `securityPostValidation` expression; a read declares one unless it is open to every authenticated user, which its pull request states ([ADR-0070](../adr/0070-apip-authorize-every-write-operation-through-a-voter.md)).
- `PluginResource`, `ListPluginResource` and `StandardMacroResource` declare none.
- An operation checks a permission, never a role. Admins pass every check: [`CredentialTransformer`](../../../src/App/Security/Infrastructure/Dbal/CredentialTransformer.php) gives them `ROLE_SUPER_ADMIN`, and `Credential::isPermissionGranted()` returns true for it. A voter needs no admin case.
- A read operation accepts both the read and the read-write permission: `is_granted("<CanRead>") or is_granted("<CanReadAndWrite>")`.
- A permission does not replace the access scope: listings and single-resource reads of resources restricted by ACL go through it ([ADR-0015](../adr/0015-apip-scope-resource-access-with-acting-user-and-access-scope.md)). Some resources outside ACL are filtered by permission, such as commands: [`ReadCommandVoter`](../../../src/App/MonitoringConfiguration/Infrastructure/Security/ReadCommandVoter.php), [`ListCommandsProvider`](../../../src/App/MonitoringConfiguration/Infrastructure/ApiPlatform/State/Command/ListCommandsProvider.php).
- A voter's `supports()` accepts only its own enum (`<Enum>::tryFrom($attribute) !== null`). It reads the permissions from `CredentialUser::$credential`.

## Add a permission

1. **Enum.** `<Context>/Domain/Security/<Feature>PermissionEnum.php`, string-backed, cases `CanRead` and `CanReadAndWrite`, values `can_read_<feature>` and `can_read_and_write_<feature>`. Example: [`HostSeverityPermissionEnum`](../../../src/App/MonitoringConfiguration/Domain/Security/HostSeverityPermissionEnum.php).
2. **Legacy mapping**, in [`CredentialTransformer`](../../../src/App/Security/Infrastructure/Dbal/CredentialTransformer.php):
   - `LEGACY_PERMISSION_MAP`: a topology role, `ROLE_<TOPOLOGY_PATH>_R` or `_RW`, to a permission. The role names are built by `DbalCredentialRepository::buildTopologyPermissions()` from the user's ACL menu access.
   - `LEGACY_ROLE_MAP`: an ACL action rule name (`acl_actions_rules.acl_action_name`) to a permission, such as `create_edit_poller_cfg`.
3. **Voter.** `<Context>/Infrastructure/Security/<Feature>PermissionVoter.php`. Example: [`HostSeverityPermissionVoter`](../../../src/App/MonitoringConfiguration/Infrastructure/Security/HostSeverityPermissionVoter.php).
4. **Resource.** A `security` expression and a `securityMessage` on each operation. Examples: [`HostSeverityResource`](../../../src/App/MonitoringConfiguration/Infrastructure/ApiPlatform/Resource/HostSeverity/HostSeverityResource.php) for a listing, [`PollerResource`](../../../src/App/MonitoringConfiguration/Infrastructure/ApiPlatform/Resource/Poller/PollerResource.php) for an action rule (`CanCreateEdit` on `Post`).

## When the decision depends on the resource

- `security` may use `object`. API Platform then evaluates it after the provider has loaded the resource. Without `object`, it runs before the read.
- `securityPostValidation` runs after the request body is deserialized and validated. Use it when the decision depends on the submitted data.
- One voter per action, deciding on the resource: [`CommandResource`](../../../src/App/MonitoringConfiguration/Infrastructure/ApiPlatform/Resource/Command/CommandResource.php) passes `object` to the voters of `CommandActionEnum` (such as [`ReadCommandVoter`](../../../src/App/MonitoringConfiguration/Infrastructure/Security/ReadCommandVoter.php)). They grant access from the permission of the command's type.
- Per item, in a provider or a processor: ask the voter through `Security::isGranted()`, as [`ListCommandsProvider`](../../../src/App/MonitoringConfiguration/Infrastructure/ApiPlatform/State/Command/ListCommandsProvider.php) does to filter the commands by type.
- Permission plus access to one resource: [`InstallationCommandVoter`](../../../src/App/MonitoringConfiguration/Infrastructure/Security/InstallationCommandVoter.php) checks the permission, then the poller access through `ResourceAccessRepository`.

## Pitfalls

- **One granting voter is enough.** The new kernel sets no decision strategy in `config.new/packages/security.yaml`, so Symfony's default `affirmative` applies. Access is denied only when no voter grants it, including when all abstain. A voter whose `supports()` is too broad can grant an attribute it does not own. The `unanimous` strategy in `config/packages/security.yaml` applies to the legacy kernel only.
- **`ROLE_CLOUD_ADMIN` is not a super admin.** It gives unrestricted resource access ([ADR-0015](../adr/0015-apip-scope-resource-access-with-acting-user-and-access-scope.md)) but no permission. A cloud admin still needs each permission from its ACL.
- **Admins get no topology permission.** `DbalCredentialRepository` skips the topology rules for them, because `isPermissionGranted()` already returns true. Check a permission through `isPermissionGranted()`, never by reading `Credential::$permissions`.
