import { platformFeaturesAtom, userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { useCallback } from 'react';

import type { Poller } from './models';

interface UsePermissionsState {
  canManage: (pollers?: Array<Poller>) => boolean;
}

// On a cloud platform, only an administrator manages an agent linked to the
// central.
export const usePermissions = (): UsePermissionsState => {
  const { isAdmin } = useAtomValue(userAtom);
  const isCloudPlatform = !!useAtomValue(platformFeaturesAtom)?.isCloudPlatform;

  const canManage = useCallback(
    (pollers: Array<Poller> = []) =>
      !!isAdmin ||
      !isCloudPlatform ||
      !pollers.some(({ isCentral }) => isCentral),
    [isAdmin, isCloudPlatform]
  );

  return { canManage };
};
