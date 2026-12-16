import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';
import { useTranslation } from 'react-i18next';

import type { ResourceRow } from '../../../Configuration/models';
import { performancesBaseEndpoint } from './endpoints';

interface Props {
  getEndpoint: ({ id }: { id: number | string }) => string;
  labelChanged: string;
}

// Makes a row the default one; the API takes it off the previous default.
export const useMakeDefault = ({
  getEndpoint,
  labelChanged
}: Props): ((row: ResourceRow) => void) => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const queryClient = useQueryClient();

  const { mutateAsync } = useMutationQuery<
    { is_default: boolean },
    { id: number | string }
  >({
    baseEndpoint: performancesBaseEndpoint,
    getEndpoint: ({ id }) => getEndpoint({ id }),
    method: Method.PATCH
  });

  return useCallback(
    ({ id }: ResourceRow): void => {
      mutateAsync({
        _meta: { id: id as number },
        payload: { is_default: true }
      }).then((response) => {
        // Two rows change: the listing and any detail read are stale.
        queryClient.invalidateQueries({ queryKey: ['listResources'] });
        queryClient.resetQueries({ queryKey: ['getDetails'] });

        if ((response as ResponseError)?.isError) {
          return;
        }

        showSuccessMessage(t(labelChanged));
      });
    },
    [labelChanged, mutateAsync, queryClient, showSuccessMessage, t]
  );
};
