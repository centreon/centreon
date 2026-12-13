import { aclAtom, defaultAcl, userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import type { Downtime } from '../models';
import { isActive } from '../utils';

interface Permissions {
  canAdd: boolean;
  // Whether the API would cancel the downtime and the user may.
  canCancel: (downtime: Downtime) => boolean;
  // Hosts, host groups and pollers.
  canScheduleHosts: boolean;
  // Services and service groups, and the services of the hosts picked.
  canScheduleServices: boolean;
  // Whether the permissions and the action rights have been received: until
  // then, every right reads as refused.
  isLoaded: boolean;
}

// What the user may do, as the API decides it: writing needs the page in read
// and write mode, then the downtime action right of the kind of resource. The
// API checks every write again: this only spares offering what it refuses.
export const usePermissions = (): Permissions => {
  const userPermissions = useAtomValue(userPermissionsAtom);
  const acl = useAtomValue(aclAtom);

  const canWrite = !!userPermissions?.monitoring_downtime_write;
  const canScheduleHosts = canWrite && !!acl?.actions?.host?.downtime;
  const canScheduleServices = canWrite && !!acl?.actions?.service?.downtime;

  return {
    canAdd: canScheduleHosts || canScheduleServices,
    canCancel: (downtime: Downtime): boolean =>
      (downtime.isCancellable ?? isActive(downtime)) &&
      (downtime.resourceType === 'host'
        ? canScheduleHosts
        : canScheduleServices),
    canScheduleHosts,
    canScheduleServices,
    // Both are loaded at start-up, separately: the ACL is its default until
    // it arrives.
    isLoaded: userPermissions !== null && acl !== defaultAcl
  };
};
