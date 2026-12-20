import { Method, useMutationQuery, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  getUserSessionsEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import {
  getActionOutcome,
  unconfirmedStatusCodes
} from '../api/getActionOutcome';
import {
  labelActionUnconfirmed,
  labelUserDisconnected
} from '../translatedLabels';
import { useReloadSessions } from './useReloadSessions';

interface LogoutUserState {
  isMutating: boolean;
  // Resolves with whether the API confirmed the logout; never rejects.
  logoutUser: (userId: number) => Promise<boolean>;
}

export const useLogoutUser = (): LogoutUserState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage } = useSnackbar();
  const reload = useReloadSessions();

  const { isMutating, mutateAsync } = useMutationQuery<
    object,
    { userId: number }
  >({
    baseEndpoint: sessionsBaseEndpoint,
    getEndpoint: getUserSessionsEndpoint,
    // told once, below
    httpCodesBypassErrorSnackbar: unconfirmedStatusCodes,
    method: Method.DELETE
  });

  const logoutUser = async (userId: number): Promise<boolean> => {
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
      showSuccessMessage(t(labelUserDisconnected));
    }
    if (outcome === 'unconfirmed') {
      showErrorMessage(t(labelActionUnconfirmed));
    }

    return outcome === 'done';
  };

  return { isMutating, logoutUser };
};
