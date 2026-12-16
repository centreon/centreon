import {
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

// Read and write access to a page, or an administrator.
export const useCanWrite = (permission: keyof UserPermissions): boolean => {
  const user = useAtomValue(userAtom);
  const userPermissions = useAtomValue(userPermissionsAtom);

  return !!user?.isAdmin || !!userPermissions?.[permission];
};
