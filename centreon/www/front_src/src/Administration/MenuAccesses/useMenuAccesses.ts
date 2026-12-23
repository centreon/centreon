import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../../Configuration/models';
import { adaptFormToApiPayload } from './api/adapter';
import { menuAccessDecoder, menuAccessesListDecoder } from './api/decoders';
import {
  duplicateMenuAccessesEndpoint,
  getMenuAccessEndpoint,
  menuAccessesBaseEndpoint,
  menuAccessesEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelStatus } from './translatedLabels';

interface UseMenuAccessesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const useMenuAccesses = (): UseMenuAccessesState => {
  const { t } = useTranslation();

  const api: APIType = useMemo(
    () => ({
      activationField: 'activated',
      adapter: (values) => adaptFormToApiPayload(values as FormValues),
      apiFormat: 'JSON-LD',
      baseEndpoint: menuAccessesBaseEndpoint,
      conflictField: 'name',
      decoders: {
        getAll: menuAccessesListDecoder,
        getOne: menuAccessDecoder
      },
      // Only the duplication takes a selection: any other write names one
      // menu access, so a selection becomes one request per row.
      endpoints: {
        create: menuAccessesEndpoint,
        deleteOne: getMenuAccessEndpoint,
        disable: getMenuAccessEndpoint,
        duplicate: duplicateMenuAccessesEndpoint,
        enable: getMenuAccessEndpoint,
        getAll: menuAccessesEndpoint,
        getOne: getMenuAccessEndpoint,
        update: getMenuAccessEndpoint
      },
      methods: {
        disable: Method.PATCH,
        enable: Method.PATCH,
        update: Method.PATCH
      },
      // The name or the alias.
      searchQueryParameter: 'search',
      writeBaseEndpoint: menuAccessesBaseEndpoint
    }),
    []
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
