import { useSnackbar } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { useAddressSearchParams } from '../../shared/hooks/useAddressSearchParams';
import { addFormResourcesAtom, isAddModalOpenAtom } from '../atoms';
import {
  labelInvalidCommentLink,
  labelNotAllowedToComment
} from '../translatedLabels';
import { usePermissions } from './usePermissions';

// Digits only: Number() would also read "1e1", "0x10" or " 7 " as ids.
const toPositiveInteger = (value: string | null): number | null => {
  if (value === null || !/^\d+$/.test(value)) {
    return null;
  }

  const parsed = Number(value);

  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
};

// Other pages open the add form with `?mode=add&host_id=<id>&name=<label>`,
// plus `service_id=<id>` for a service. Read once the rights are known, then
// removed so that a reload does not reopen the form. The name only labels the
// selection: the API checks the ids.
export const useAddFormDeepLink = (): void => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const [searchParams, setSearchParams] = useAddressSearchParams();
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);
  const setAddFormResources = useSetAtom(addFormResourcesAtom);
  const { canAdd, canCommentHosts, canCommentServices, isLoaded } =
    usePermissions();

  useEffect(() => {
    // The page may show before the rights arrive, on the full load a link from
    // another page makes.
    if (searchParams.get('mode') !== 'add' || !isLoaded) {
      return;
    }

    setSearchParams(new URLSearchParams());

    const hostId = toPositiveInteger(searchParams.get('host_id'));
    const serviceId = toPositiveInteger(searchParams.get('service_id'));
    const name = searchParams.get('name') ?? '';

    // An id given but unreadable, such as the empty service id of a service
    // not monitored yet, must not turn the link into one to another resource.
    const isUnreadable = (key: string, id: number | null): boolean =>
      searchParams.has(key) && id === null;
    if (
      isUnreadable('host_id', hostId) ||
      isUnreadable('service_id', serviceId) ||
      (serviceId !== null && hostId === null)
    ) {
      showWarningMessage(t(labelInvalidCommentLink));

      return;
    }

    const isAllowed =
      hostId === null
        ? canAdd
        : serviceId === null
          ? canCommentHosts
          : canCommentServices;

    if (!isAllowed) {
      showWarningMessage(t(labelNotAllowedToComment));

      return;
    }

    if (hostId !== null) {
      setAddFormResources(
        serviceId === null
          ? { hosts: [{ id: hostId, name }], services: [] }
          : { hosts: [], services: [{ id: `${hostId}:${serviceId}`, name }] }
      );
    }

    setIsAddModalOpen(true);
  }, [
    canAdd,
    canCommentHosts,
    canCommentServices,
    isLoaded,
    searchParams,
    setAddFormResources,
    setIsAddModalOpen,
    setSearchParams,
    showWarningMessage,
    t
  ]);
};
