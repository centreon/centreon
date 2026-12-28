import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type APIType,
  FieldType,
  type FilterConfiguration
} from '../Configuration/models';
import { adaptFormToAPI } from './adapters';
import {
  agentConfigurationsListingDecoder,
  getAgentConfigurationFormDecoder
} from './api/decoders';
import {
  agentConfigurationsBaseEndpoint,
  agentConfigurationsEndpoint,
  getAgentConfigurationEndpoint,
  getPollersEndpoint
} from './api/endpoints';
import { getAgentTypes } from './options';
import { labelAgentType, labelName, labelPoller } from './translatedLabels';

interface UseAgentConfigurationsState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

const getApi = (t: TFunction): APIType => ({
  adapter: adaptFormToAPI as APIType['adapter'],
  apiFormat: 'JSON-LD',
  baseEndpoint: agentConfigurationsBaseEndpoint,
  conflictField: 'name',
  decoders: {
    getAll: agentConfigurationsListingDecoder,
    getOne: getAgentConfigurationFormDecoder(t)
  },
  endpoints: {
    create: agentConfigurationsEndpoint,
    deleteOne: getAgentConfigurationEndpoint,
    getAll: agentConfigurationsEndpoint,
    getOne: getAgentConfigurationEndpoint,
    update: getAgentConfigurationEndpoint
  },
  writeBaseEndpoint: agentConfigurationsBaseEndpoint
});

export const useAgentConfigurations = (): UseAgentConfigurationsState => {
  const { t } = useTranslation();

  const api = useMemo(() => getApi(t), [t]);

  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      {
        fieldName: 'name',
        fieldType: FieldType.Text,
        name: t(labelName)
      },
      {
        fieldName: 'type',
        fieldType: FieldType.MultiAutocomplete,
        name: t(labelAgentType),
        options: getAgentTypes(t)
      },
      {
        fieldName: 'poller_id',
        fieldType: FieldType.MultiConnectedAutocomplete,
        getEndpoint: getPollersEndpoint as never,
        name: t(labelPoller)
      }
    ],
    [t]
  );

  return { api, filtersConfiguration };
};
