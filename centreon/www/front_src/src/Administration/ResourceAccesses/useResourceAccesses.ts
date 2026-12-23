import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../../Configuration/models';
import { adaptFormToApiPayload } from './api/adapter';
import {
  resourceAccessDecoder,
  resourceAccessesListDecoder
} from './api/decoders';
import {
  duplicateResourceAccessesEndpoint,
  getResourceAccessEndpoint,
  resourceAccessesBaseEndpoint,
  resourceAccessesEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelStatus } from './translatedLabels';

interface UseResourceAccessesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const useResourceAccesses = (): UseResourceAccessesState => {
  const { t } = useTranslation();

  const api: APIType = useMemo(
    () => ({
      activationField: 'activated',
      adapter: (values) => adaptFormToApiPayload(values as FormValues),
      apiFormat: 'JSON-LD',
      baseEndpoint: resourceAccessesBaseEndpoint,
      conflictField: 'name',
      decoders: {
        getAll: resourceAccessesListDecoder,
        getOne: resourceAccessDecoder
      },
      // Only the duplication takes a selection: any other write names one
      // resource access, so a selection becomes one request per row.
      endpoints: {
        create: resourceAccessesEndpoint,
        deleteOne: getResourceAccessEndpoint,
        disable: getResourceAccessEndpoint,
        duplicate: duplicateResourceAccessesEndpoint,
        enable: getResourceAccessEndpoint,
        getAll: resourceAccessesEndpoint,
        getOne: getResourceAccessEndpoint,
        update: getResourceAccessEndpoint
      },
      methods: {
        disable: Method.PATCH,
        enable: Method.PATCH,
        update: Method.PATCH
      },
      // The name or the description.
      searchQueryParameter: 'search',
      writeBaseEndpoint: resourceAccessesBaseEndpoint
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
