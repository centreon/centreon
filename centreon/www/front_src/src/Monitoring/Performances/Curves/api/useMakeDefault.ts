import {
  Method,
  type ResponseError,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';
import { useSetAtom } from 'jotai';
import { useCallback } from 'react';
import { useTranslation } from 'react-i18next';

import { selectedRowsAtom } from '../../../../Configuration/ConfigurationBase/Listing/atoms';
import type { ResourceRow } from '../../../../Configuration/models';
import { labelDefaultCurveChanged } from '../translatedLabels';
import { curvesBaseEndpoint, getCurveEndpoint } from './endpoints';

// Makes a curve the default one; the API takes it off the previous default.
export const useMakeDefault = (): ((row: ResourceRow) => void) => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const queryClient = useQueryClient();
  const setSelectedRows = useSetAtom(selectedRowsAtom);

  const { mutateAsync } = useMutationQuery<
    { is_default: boolean },
    { id: number | string }
  >({
    baseEndpoint: curvesBaseEndpoint,
    getEndpoint: ({ id }) => getCurveEndpoint({ id }),
    method: Method.PATCH
  });

  return useCallback(
    ({ id }: ResourceRow): void => {
      mutateAsync({
        _meta: { id: id as number },
        payload: { is_default: true }
      }).then((response) => {
        // Two curves change: the listing and any detail read are stale.
        queryClient.invalidateQueries({ queryKey: ['listResources'] });
        queryClient.resetQueries({ queryKey: ['getDetails'] });

        if ((response as ResponseError)?.isError) {
          return;
        }

        // The default curve cannot be deleted: out of a bulk action.
        setSelectedRows(
          (rows) =>
            (rows as Array<ResourceRow>).filter(
              (row) => row.id !== id
            ) as typeof rows
        );
        showSuccessMessage(t(labelDefaultCurveChanged));
      });
    },
    [mutateAsync, queryClient, setSelectedRows, showSuccessMessage, t]
  );
};
