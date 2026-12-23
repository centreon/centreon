import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../../Configuration/models';
import { adaptFormToApiPayload } from './api/adapter';
import { actionAccessDecoder, actionAccessesListDecoder } from './api/decoders';
import {
  actionAccessesBaseEndpoint,
  actionAccessesEndpoint,
  duplicateActionAccessesEndpoint,
  getActionAccessEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelStatus } from './translatedLabels';

interface UseActionAccessesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const useActionAccesses = (): UseActionAccessesState => {
  const { t } = useTranslation();

  const api: APIType = useMemo(
    () => ({
      activationField: 'activated',
      adapter: (values) => adaptFormToApiPayload(values as FormValues),
      apiFormat: 'JSON-LD',
      baseEndpoint: actionAccessesBaseEndpoint,
      conflictField: 'name',
      decoders: {
        getAll: actionAccessesListDecoder,
        getOne: actionAccessDecoder
      },
      // Only the duplication takes a selection: any other write names one
      // action access, so a selection becomes one request per row.
      endpoints: {
        create: actionAccessesEndpoint,
        deleteOne: getActionAccessEndpoint,
        disable: getActionAccessEndpoint,
        duplicate: duplicateActionAccessesEndpoint,
        enable: getActionAccessEndpoint,
        getAll: actionAccessesEndpoint,
        getOne: getActionAccessEndpoint,
        update: getActionAccessEndpoint
      },
      methods: {
        disable: Method.PATCH,
        enable: Method.PATCH,
        update: Method.PATCH
      },
      // The name or the description.
      searchQueryParameter: 'search',
      writeBaseEndpoint: actionAccessesBaseEndpoint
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
