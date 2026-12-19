import { Method, useMutationQuery, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  getUserSessionsEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import { getActionOutcome } from '../api/getActionOutcome';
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
    method: Method.DELETE
  });

  const logoutUser = async (userId: number): Promise<boolean> => {
    try {
      const outcome = getActionOutcome(
        await mutateAsync({ _meta: { userId } })
      );

      if (outcome === 'done') {
        showSuccessMessage(t(labelUserDisconnected));
      }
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

  return { isMutating, logoutUser };
};
