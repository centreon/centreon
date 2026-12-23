import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import {
  accessRulesReloadBaseEndpoint,
  accessRulesReloadEndpoint
} from '../api/endpoints';
import { labelReloadFailed, labelReloadRequested } from '../translatedLabels';
import { connectedUsersQueryKey } from './useConnectedUsers';

interface ReloadAccessRulesState {
  isReloading: boolean;
  // For every connected user without ids. Resolves with whether the API
  // accepted the request.
  reload: (userIds?: Array<number>) => Promise<boolean>;
}

export const useReloadAccessRules = (): ReloadAccessRulesState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage } = useSnackbar();
  const queryClient = useQueryClient();

  const { isMutating, mutateAsync } = useMutationQuery<object, undefined>({
    baseEndpoint: accessRulesReloadBaseEndpoint,
    getEndpoint: () => accessRulesReloadEndpoint,
    method: Method.POST
  });

  const reload = async (userIds?: Array<number>): Promise<boolean> => {
    const response = await mutateAsync({
      payload: userIds ? { user_ids: userIds } : {}
    });

    queryClient.invalidateQueries({ queryKey: [connectedUsersQueryKey] });

    // A refusal whose body is not JSON resolves to null, with no message.
    if (response === null) {
      showErrorMessage(t(labelReloadFailed));

      return false;
    }

    if ((response as ResponseError)?.isError) {
      return false;
    }

    showSuccessMessage(t(labelReloadRequested));

    return true;
  };

  return { isReloading: isMutating, reload };
};
