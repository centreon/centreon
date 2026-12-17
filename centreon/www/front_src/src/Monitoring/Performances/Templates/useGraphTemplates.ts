import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../../../Configuration/models';
import { performancesBaseEndpoint } from '../shared/endpoints';
import { adaptFormToApiPayload } from './api/adapter';
import {
  graphTemplateFormDecoder,
  graphTemplatesListDecoder
} from './api/decoders';
import {
  duplicateGraphTemplatesEndpoint,
  getGraphTemplateEndpoint,
  graphTemplatesEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelName } from './translatedLabels';

interface UseGraphTemplatesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const api: APIType = {
  adapter: (values) => adaptFormToApiPayload(values as FormValues),
  apiFormat: 'JSON-LD',
  baseEndpoint: performancesBaseEndpoint,
  decoders: {
    getAll: graphTemplatesListDecoder,
    getOne: graphTemplateFormDecoder
  },
  // A deletion names one template, so a selection becomes one request per row.
  endpoints: {
    create: graphTemplatesEndpoint,
    deleteOne: getGraphTemplateEndpoint,
    duplicate: duplicateGraphTemplatesEndpoint,
    getAll: graphTemplatesEndpoint,
    getOne: getGraphTemplateEndpoint,
    update: getGraphTemplateEndpoint
  },
  methods: { update: Method.PATCH },
  writeBaseEndpoint: performancesBaseEndpoint
};

export const useGraphTemplates = (): UseGraphTemplatesState => {
  const { t } = useTranslation();

  // The name alone: the search bar is the whole filter.
  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      { fieldName: 'name', fieldType: FieldType.Text, name: t(labelName) }
    ],
    [t]
  );

  return { api, filtersConfiguration };
};
