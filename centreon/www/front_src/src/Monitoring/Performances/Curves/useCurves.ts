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
import { curveFormDecoder, curvesListDecoder } from './api/decoders';
import {
  curvesEndpoint,
  duplicateCurvesEndpoint,
  getCurveEndpoint
} from './api/endpoints';
import type { FormValues } from './models';
import { labelMetricName, labelName } from './translatedLabels';

interface UseCurvesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

export const api: APIType = {
  adapter: (values) => adaptFormToApiPayload(values as FormValues),
  apiFormat: 'JSON-LD',
  baseEndpoint: performancesBaseEndpoint,
  decoders: { getAll: curvesListDecoder, getOne: curveFormDecoder },
  // A deletion names one curve, so a selection becomes one request per row.
  endpoints: {
    create: curvesEndpoint,
    deleteOne: getCurveEndpoint,
    duplicate: duplicateCurvesEndpoint,
    getAll: curvesEndpoint,
    getOne: getCurveEndpoint,
    update: getCurveEndpoint
  },
  methods: { update: Method.PATCH },
  writeBaseEndpoint: performancesBaseEndpoint
};

export const useCurves = (): UseCurvesState => {
  const { t } = useTranslation();

  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      {
        fieldName: 'name',
        fieldType: FieldType.Text,
        name: t(labelName)
      },
      {
        fieldName: 'metric_name',
        fieldType: FieldType.Text,
        name: t(labelMetricName)
      }
    ],
    [t]
  );

  return { api, filtersConfiguration };
};
