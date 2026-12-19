import { Method, useMutationQuery, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  getLdapSynchronizationEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import { getActionOutcome } from '../api/getActionOutcome';
import { labelActionUnconfirmed } from '../translatedLabels';
import { useReloadSessions } from './useReloadSessions';

interface RequestLdapSynchronizationState {
  isMutating: boolean;
  // Resolves with whether the API confirmed the request; never rejects.
  requestLdapSynchronization: (userId: number) => Promise<boolean>;
}

// The user's sessions end, and their data is read from the directory at
// their next login.
export const useRequestLdapSynchronization =
  (): RequestLdapSynchronizationState => {
    const { t } = useTranslation();
    const { showErrorMessage } = useSnackbar();
    const reload = useReloadSessions();

    const { isMutating, mutateAsync } = useMutationQuery<
      object,
      { userId: number }
    >({
      baseEndpoint: sessionsBaseEndpoint,
      getEndpoint: getLdapSynchronizationEndpoint,
      method: Method.POST
    });

    const requestLdapSynchronization = async (
      userId: number
    ): Promise<boolean> => {
      try {
        const outcome = getActionOutcome(
          await mutateAsync({ _meta: { userId } })
        );

        if (outcome === 'unconfirmed') {
          showErrorMessage(t(labelActionUnconfirmed));
        }

        return outcome === 'done';
      } catch {
        showErrorMessage(t(labelActionUnconfirmed));

        return false;
      } finally {
        // whatever the answer, the listing shows what the sessions now are
        reload();
      }
    };

    return { isMutating, requestLdapSynchronization };
  };
