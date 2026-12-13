import { useSetAtom } from 'jotai';
import { useCallback } from 'react';

import { useAddFormDeepLink } from '../../shared/hooks/useAddFormDeepLink';
import {
  commentHostsEndpoint,
  commentServicesEndpoint
} from '../api/endpoints';
import { addFormResourcesAtom, isAddModalOpenAtom } from '../atoms';
import {
  labelInvalidCommentLink,
  labelNotAllowedToComment
} from '../translatedLabels';
import { usePermissions } from './usePermissions';

const selectors = {
  hosts: commentHostsEndpoint,
  services: commentServicesEndpoint
};

const labels = {
  invalidLink: labelInvalidCommentLink,
  notAllowed: labelNotAllowedToComment
};

// Other pages open the add form with `?mode=add&host_id=<id>`, plus
// `service_id=<id>` for a service.
export const useCommentFormDeepLink = (): void => {
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);
  const setAddFormResources = useSetAtom(addFormResourcesAtom);
  const { canAdd, canCommentHosts, canCommentServices, isLoaded } =
    usePermissions();

  const isAllowed = useCallback(
    ({
      hostId,
      serviceId
    }: {
      hostId: number | null;
      serviceId: number | null;
    }): boolean => {
      if (hostId === null) {
        return canAdd;
      }

      return serviceId === null ? canCommentHosts : canCommentServices;
    },
    [canAdd, canCommentHosts, canCommentServices]
  );

  const open = useCallback(
    (selection: Parameters<typeof setAddFormResources>[0]): void => {
      setAddFormResources(selection);
      setIsAddModalOpen(true);
    },
    [setAddFormResources, setIsAddModalOpen]
  );

  useAddFormDeepLink({ isAllowed, isLoaded, labels, open, selectors });
};
