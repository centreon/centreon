import { useSetAtom } from 'jotai';
import { useCallback } from 'react';

import {
  type FilterLink,
  useAddFormDeepLink
} from '../../shared/hooks/useAddFormDeepLink';
import {
  downtimeHostsEndpoint,
  downtimeServicesEndpoint
} from '../api/endpoints';
import {
  addFormResourcesAtom,
  filtersAtom,
  filtersVersionAtom,
  isAddModalOpenAtom,
  pageAtom
} from '../atoms';
import {
  labelInvalidDowntimeLink,
  labelNotAllowedToScheduleDowntime
} from '../translatedLabels';
import { defaultFilters } from '../utils';
import { usePermissions } from './usePermissions';

const selectors = {
  hosts: downtimeHostsEndpoint,
  services: downtimeServicesEndpoint
};

const labels = {
  invalidLink: labelInvalidDowntimeLink,
  notAllowed: labelNotAllowedToScheduleDowntime
};

// The links other pages make to this one:
// - `?mode=add&host_id=<id>`, plus `service_id=<id>` for a service, opens
//   the add form on that resource; `?mode=add` alone, empty;
// - `?search=<text>`, `?host_name=<text>` and `?service_name=<text>` list the
//   downtimes matching them, over the default filters so that none stored
//   from an earlier visit hides them.
export const useDeepLinks = (): { hasPendingFilterLink: boolean } => {
  const setFilters = useSetAtom(filtersAtom);
  const setFiltersVersion = useSetAtom(filtersVersionAtom);
  const setPage = useSetAtom(pageAtom);
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);
  const setAddFormResources = useSetAtom(addFormResourcesAtom);
  const { canAdd, canScheduleHosts, canScheduleServices, isLoaded } =
    usePermissions();

  const applyFilters = useCallback(
    (link: FilterLink): void => {
      setFilters({
        ...defaultFilters,
        hostName: link.host_name ?? '',
        search: link.search ?? '',
        serviceName: link.service_name ?? ''
      });
      setFiltersVersion((version) => version + 1);
      setPage(1);
    },
    [setFilters, setFiltersVersion, setPage]
  );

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

      return serviceId === null ? canScheduleHosts : canScheduleServices;
    },
    [canAdd, canScheduleHosts, canScheduleServices]
  );

  const open = useCallback(
    (selection: Parameters<typeof setAddFormResources>[0]): void => {
      setAddFormResources(selection);
      setIsAddModalOpen(true);
    },
    [setAddFormResources, setIsAddModalOpen]
  );

  return useAddFormDeepLink({
    applyFilters,
    isAllowed,
    isLoaded,
    labels,
    open,
    selectors
  });
};
