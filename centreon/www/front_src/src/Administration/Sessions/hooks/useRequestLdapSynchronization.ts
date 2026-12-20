import { Method, useMutationQuery, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  getLdapSynchronizationEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import {
  getActionOutcome,
  unconfirmedStatusCodes
} from '../api/getActionOutcome';
import {
  labelActionUnconfirmed,
  labelLdapSynchronizationRequested
} from '../translatedLabels';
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
    const { showErrorMessage, showSuccessMessage } = useSnackbar();
    const reload = useReloadSessions();

    const { isMutating, mutateAsync } = useMutationQuery<
      object,
      { userId: number }
    >({
      baseEndpoint: sessionsBaseEndpoint,
      getEndpoint: getLdapSynchronizationEndpoint,
      // told once, below
      httpCodesBypassErrorSnackbar: unconfirmedStatusCodes,
      method: Method.POST
    });

    const requestLdapSynchronization = async (
      userId: number
    ): Promise<boolean> => {
      let response: unknown = null;

      try {
        response = await mutateAsync({ _meta: { userId } });
      } catch (error) {
        // biome-ignore lint/suspicious/noConsole: the snackbar says the action is unconfirmed, the console tells why
        console.error(error);
      } finally {
        // whatever the answer, the listing shows what the sessions now are
        reload();
      }

      const outcome = getActionOutcome(response);

      if (outcome === 'done') {
        showSuccessMessage(t(labelLdapSynchronizationRequested));
      }
      if (outcome === 'unconfirmed') {
        showErrorMessage(t(labelActionUnconfirmed));
      }

      return outcome === 'done';
    };

    return { isMutating, requestLdapSynchronization };
  };
