import { Method } from '@centreon/ui';
import { platformFeaturesAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { labelAlias, labelName } from '../ConfigurationBase/translatedLabels';
import { type APIType, FieldType, type FilterConfiguration } from '../models';
import {
  getDuplicateServiceGroupEndpoint,
  getServiceGroupEndpoint,
  serviceGroupDetailDecoder,
  serviceGroupsBaseEndpoint,
  serviceGroupsListDecoder,
  serviceGroupsListEndpoint
} from './api';
import { getPayload } from './Form';
import type { ServiceGroupFormValues } from './models';
import { labelStatus } from './translatedLabels';

interface UseServiceGroupsState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

const getApi = ({
  isCloudPlatform
}: {
  isCloudPlatform: boolean;
}): APIType => ({
  activationField: 'activated',
  adapter: (values) =>
    getPayload(values as ServiceGroupFormValues, { isCloudPlatform }),
  apiFormat: 'JSON-LD',
  baseEndpoint: serviceGroupsBaseEndpoint,
  decoders: {
    getAll: serviceGroupsListDecoder,
    getOne: serviceGroupDetailDecoder
  },
  // Every write names one group, so a selection becomes one request per row.
  endpoints: {
    create: serviceGroupsListEndpoint,
    deleteOne: getServiceGroupEndpoint,
    disable: getServiceGroupEndpoint,
    duplicate: getDuplicateServiceGroupEndpoint,
    enable: getServiceGroupEndpoint,
    getAll: serviceGroupsListEndpoint,
    getOne: getServiceGroupEndpoint,
    update: getServiceGroupEndpoint
  },
  // A name already used, or a value the API refuses, shows on its field.
  fieldErrorStatuses: [422],
  // The duplicate route makes one copy and takes no body (MON-213279), so
  // there is no copy count to ask for.
  isSingleDuplicate: true,
  methods: {
    disable: Method.PATCH,
    enable: Method.PATCH,
    // A partial update: a key the form leaves out keeps its stored value.
    update: Method.PATCH
  },
  // The bar searches the name or the alias; the filters keep one field each.
  searchQueryParameter: 'search',
  writeBaseEndpoint: serviceGroupsBaseEndpoint
});

const useServiceGroups = (): UseServiceGroupsState => {
  const { t } = useTranslation();

  const isCloudPlatform = !!useAtomValue(platformFeaturesAtom)?.isCloudPlatform;

  const api = useMemo(() => getApi({ isCloudPlatform }), [isCloudPlatform]);

  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      {
        fieldName: 'name',
        fieldType: FieldType.Text,
        name: t(labelName)
      },
      {
        fieldName: 'alias',
        fieldType: FieldType.Text,
        name: t(labelAlias)
      },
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

export default useServiceGroups;
