import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  getUserSessionsEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import { labelUserDisconnected } from '../translatedLabels';
import { useReloadSessions } from './useReloadSessions';

interface LogoutUserState {
  isMutating: boolean;
  // Resolves with whether the user was logged out.
  logoutUser: (userId: number) => Promise<boolean>;
}

// Ends every session of the user. A refusal is told by the API's message.
export const useLogoutUser = (): LogoutUserState => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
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
    const response = await mutateAsync({ _meta: { userId } });
    const isLoggedOut = !(response as ResponseError | null)?.isError;

    if (isLoggedOut) {
      showSuccessMessage(t(labelUserDisconnected));
    }
    reload();

    return isLoggedOut;
  };

  return { isMutating, logoutUser };
};
