import { Method, type ResponseError, useMutationQuery } from '@centreon/ui';

import {
  getLdapSynchronizationEndpoint,
  sessionsBaseEndpoint
} from '../api/endpoints';
import { useReloadSessions } from './useReloadSessions';

interface RequestLdapSynchronizationState {
  isMutating: boolean;
  // Resolves with whether the synchronization was requested.
  requestLdapSynchronization: (userId: number) => Promise<boolean>;
}

// The user's sessions end, and the user's data is read from the directory at
// the next login. A refusal is told by the API's message.
export const useRequestLdapSynchronization =
  (): RequestLdapSynchronizationState => {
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
      const response = await mutateAsync({ _meta: { userId } });
      reload();

      return !(response as ResponseError | null)?.isError;
    };

    return { isMutating, requestLdapSynchronization };
  };
