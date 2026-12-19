import { userAtom, userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

// Read and write access to the page, or an administrator.
export const useCanWrite = (): boolean => {
  const user = useAtomValue(userAtom);
  const userPermissions = useAtomValue(userPermissionsAtom);

  return (
    !!user?.isAdmin || !!userPermissions?.monitoring_performance_curve_write
  );
};
