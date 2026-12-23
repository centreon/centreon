import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../../Configuration/models';
import { adaptFormToApiPayload } from './api/adapter';
import { accessGroupsListDecoder, getAccessGroupDecoder } from './api/decoders';
import {
  accessGroupsBaseEndpoint,
  accessGroupsEndpoint,
  duplicateAccessGroupsEndpoint,
  getAccessGroupEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelStatus } from './translatedLabels';

interface UseAccessGroupsState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const useAccessGroups = (): UseAccessGroupsState => {
  const { t } = useTranslation();

  const api: APIType = useMemo(
    () => ({
      activationField: 'activated',
      adapter: (values) => adaptFormToApiPayload(values as FormValues),
      apiFormat: 'JSON-LD',
      baseEndpoint: accessGroupsBaseEndpoint,
      conflictField: 'name',
      decoders: {
        getAll: accessGroupsListDecoder,
        getOne: getAccessGroupDecoder(t)
      },
      // Only the duplication takes a selection: any other write names one
      // group, so a selection becomes one request per row.
      endpoints: {
        create: accessGroupsEndpoint,
        deleteOne: getAccessGroupEndpoint,
        disable: getAccessGroupEndpoint,
        duplicate: duplicateAccessGroupsEndpoint,
        enable: getAccessGroupEndpoint,
        getAll: accessGroupsEndpoint,
        getOne: getAccessGroupEndpoint,
        update: getAccessGroupEndpoint
      },
      methods: {
        disable: Method.PATCH,
        enable: Method.PATCH,
        update: Method.PATCH
      },
      // The name or the alias.
      searchQueryParameter: 'search',
      writeBaseEndpoint: accessGroupsBaseEndpoint
    }),
    [t]
  );

  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      {
        fieldName: 'activated',
        fieldType: FieldType.Status,
        name: t(labelStatus)
      }
    ],
    [t]
  );

  return { api, filtersConfiguration };
};
