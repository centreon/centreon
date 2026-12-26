import { Method } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { type APIType, FieldType, type FilterConfiguration } from '../models';
import { getPayload } from '../ResourceForm/blocks';
import {
  getDuplicateServiceTemplateEndpoint,
  getServiceTemplateDecoder,
  getServiceTemplateEndpoint,
  serviceTemplatesBaseEndpoint,
  serviceTemplatesListDecoder,
  serviceTemplatesListEndpoint
} from './api';
import { blocks, type FormValues, type PlatformContext } from './Form/sections';
import { labelLockedElements, labelName } from './translatedLabels';

interface UseServiceTemplatesState {
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
}

const getAdapter = (context: PlatformContext) => (data: unknown) =>
  getPayload(blocks, data as FormValues, context);

// No `activationField`: a service template cannot be enabled or disabled.
const getApi = (context: PlatformContext): APIType => ({
  adapter: getAdapter(context),
  apiFormat: 'JSON-LD',
  baseEndpoint: serviceTemplatesBaseEndpoint,
  // Two templates cannot share a name: the server answers 409.
  conflictField: 'name',
  decoders: {
    getAll: serviceTemplatesListDecoder,
    getOne: getServiceTemplateDecoder(context)
  },
  // Every write names one template, so a selection becomes one request per row.
  endpoints: {
    create: serviceTemplatesListEndpoint,
    deleteOne: getServiceTemplateEndpoint,
    duplicate: getDuplicateServiceTemplateEndpoint,
    getAll: serviceTemplatesListEndpoint,
    getOne: getServiceTemplateEndpoint,
    update: getServiceTemplateEndpoint
  },
  // Each call makes one copy, `<name>_1`: there is no copy count to ask for.
  isSingleDuplicate: true,
  // A partial update: a key the form leaves out keeps its stored value.
  methods: { update: Method.PATCH },
  writeBaseEndpoint: serviceTemplatesBaseEndpoint
});

const useServiceTemplates = ({
  isAdditiveInheritanceEnabled,
  isCloudPlatform
}: PlatformContext): UseServiceTemplatesState => {
  const { t } = useTranslation();

  const api = useMemo(
    () => getApi({ isAdditiveInheritanceEnabled, isCloudPlatform }),
    [isAdditiveInheritanceEnabled, isCloudPlatform]
  );

  const filtersConfiguration: Array<FilterConfiguration> = useMemo(
    () => [
      {
        // Sent as `name[lk]`.
        fieldName: 'name',
        fieldType: FieldType.Text,
        name: t(labelName)
      },
      {
        // Checked sends `include_locked=true` (locked included); unchecked, unlocked only.
        fieldName: 'include_locked',
        fieldType: FieldType.Checkbox,
        name: t(labelLockedElements)
      }
    ],
    [t]
  );

  return { api, filtersConfiguration };
};

export default useServiceTemplates;
