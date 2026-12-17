import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { monitoringBaseEndpoint } from '../api/endpoints';
import { labelServerUnreachable } from '../translatedLabels';
import { useRefreshListing } from './useRefreshListing';

interface Props {
  endpoint: string;
  // The listing to refresh once the request is accepted.
  queryKey: string;
  // Error statuses the caller reports itself, as a 422 on the form's fields.
  reportedStatuses?: Array<number>;
}

interface UseAddItemsState<Payload> {
  // Resolves with the error, or null when the request was accepted.
  add: (payload: Payload) => Promise<ResponseError | null>;
}

// The POST of an add form. A request without an answer is reported in words
// users understand, not with the browser's own text; other refusals with the
// API's message, unless the caller reports them.
export const useAddItems = <Payload extends object>({
  endpoint,
  queryKey,
  reportedStatuses = []
}: Props): UseAddItemsState<Payload> => {
  const { t } = useTranslation();
  const { showErrorMessage } = useSnackbar();
  const refresh = useRefreshListing(queryKey);

  // A refused add goes to onError: onSuccess only sees accepted ones.
  const { mutateAsync } = useMutationQuery<Payload, undefined>({
    baseEndpoint: monitoringBaseEndpoint,
    getEndpoint: () => endpoint,
    httpCodesBypassErrorSnackbar: [0, ...reportedStatuses],
    method: Method.POST,
    onSuccess: () => refresh()
  });

  const add = async (payload: Payload): Promise<ResponseError | null> => {
    const response = (await mutateAsync({ payload })) as ResponseError | null;

    if (!response?.isError) {
      return null;
    }

    if (response.statusCode === 0) {
      showErrorMessage(t(labelServerUnreachable));
    }

    return response;
  };

  return { add };
};
