import { type InputPropsWithoutGroup, InputType } from '@centreon/ui';

import type { TFunction } from 'i18next';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type FormInputs,
  getFormInputs
} from '../../../Configuration/ResourceForm/formInputs';
import {
  getBlock,
  twoColumnsFromNarrow
} from '../../../Configuration/ResourceForm/grid';
import { buildSelector } from '../../../Configuration/ResourceForm/selector';
import {
  accessGroupsEndpoint,
  hostCategoriesEndpoint,
  hostGroupsEndpoint,
  hostsEndpoint,
  imageFoldersEndpoint,
  metaServicesEndpoint,
  pollersEndpoint,
  resourceAccessesBaseEndpoint,
  serviceCategoriesEndpoint,
  serviceGroupsEndpoint
} from '../api/endpoints';
import type { FormValues } from '../models';
import {
  labelAllHostGroups,
  labelAllHosts,
  labelAllImageFolders,
  labelAllServiceGroups,
  labelComments,
  labelDescription,
  labelExcludedHosts,
  labelFilters,
  labelGeneralInformation,
  labelHostCategories,
  labelHostGroups,
  labelHosts,
  labelImageFolders,
  labelMetaServices,
  labelName,
  labelPollers,
  labelRules,
  labelServiceCategories,
  labelServiceGroups,
  labelServices
} from '../translatedLabels';
import FiltersHint from './FiltersHint';

const idPrefix = 'resource-access-form';
const switchColumns =
  'grid-cols-1 gap-x-8 items-center min-h-12 @[600px]:grid-cols-[13rem_minmax(0,1fr)]';

const getText = (
  fieldName: keyof FormValues,
  label: string,
  props: Partial<InputPropsWithoutGroup> = {}
): InputPropsWithoutGroup => ({
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  label,
  type: InputType.Text,
  ...props
});

const getSelector = (
  fieldName: keyof FormValues,
  label: string,
  endpoint: string,
  props: Partial<InputPropsWithoutGroup> = {}
): InputPropsWithoutGroup => ({
  connectedAutocomplete: buildSelector({
    baseEndpoint: resourceAccessesBaseEndpoint,
    chipColor: 'primary',
    endpoint,
    queryKey: `${idPrefix}-${fieldName}`
  }),
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  label,
  type: InputType.MultiConnectedAutocomplete,
  ...props
});

// A switch to include all of them, else a selector to choose some.
const getAllOrSome = ({
  allFieldName,
  allLabel,
  endpoint,
  fieldName,
  label
}: {
  allFieldName: keyof FormValues;
  allLabel: string;
  endpoint: string;
  fieldName: keyof FormValues;
  label: string;
}): InputPropsWithoutGroup =>
  getBlock({
    className: switchColumns,
    columns: [
      {
        dataTestId: `${idPrefix}-${allFieldName}`,
        fieldName: allFieldName,
        label: allLabel,
        type: InputType.Switch
      },
      getSelector(fieldName, label, endpoint, {
        hideInput: (values) => !!values[allFieldName]
      })
    ],
    idPrefix,
    name: `${fieldName}-block`
  });

const getSections = (t: TFunction) => [
  {
    inputs: [
      getBlock({
        className: twoColumnsFromNarrow,
        columns: [
          getText('name', t(labelName), { required: true }),
          getText('description', t(labelDescription))
        ],
        idPrefix,
        name: 'identity'
      }),
      getSelector('accessGroups', t(labelRules), accessGroupsEndpoint),
      getText('comment', t(labelComments), { text: { multilineRows: 2 } })
    ],
    label: labelGeneralInformation,
    order: 1
  },
  {
    inputs: [
      getAllOrSome({
        allFieldName: 'allHosts',
        allLabel: t(labelAllHosts),
        endpoint: hostsEndpoint,
        fieldName: 'hosts',
        label: t(labelHosts)
      }),
      getAllOrSome({
        allFieldName: 'allHostGroups',
        allLabel: t(labelAllHostGroups),
        endpoint: hostGroupsEndpoint,
        fieldName: 'hostGroups',
        label: t(labelHostGroups)
      }),
      getSelector('excludedHosts', t(labelExcludedHosts), hostsEndpoint)
    ],
    label: labelHosts,
    order: 2
  },
  {
    inputs: [
      getAllOrSome({
        allFieldName: 'allServiceGroups',
        allLabel: t(labelAllServiceGroups),
        endpoint: serviceGroupsEndpoint,
        fieldName: 'serviceGroups',
        label: t(labelServiceGroups)
      }),
      getSelector('metaServices', t(labelMetaServices), metaServicesEndpoint)
    ],
    label: labelServices,
    order: 3
  },
  {
    inputs: [
      {
        custom: { Component: FiltersHint },
        fieldName: 'filters-hint',
        label: 'filters-hint',
        type: InputType.Custom
      },
      getSelector('pollers', t(labelPollers), pollersEndpoint),
      getBlock({
        className: twoColumnsFromNarrow,
        columns: [
          getSelector(
            'hostCategories',
            t(labelHostCategories),
            hostCategoriesEndpoint
          ),
          getSelector(
            'serviceCategories',
            t(labelServiceCategories),
            serviceCategoriesEndpoint
          )
        ],
        idPrefix,
        name: 'categories'
      })
    ],
    label: labelFilters,
    order: 4
  },
  {
    inputs: [
      getAllOrSome({
        allFieldName: 'allImageFolders',
        allLabel: t(labelAllImageFolders),
        endpoint: imageFoldersEndpoint,
        fieldName: 'imageFolders',
        label: t(labelImageFolders)
      })
    ],
    label: labelImageFolders,
    order: 5
  }
];

export const useFormInputs = ({
  canEdit
}: {
  canEdit: boolean;
}): FormInputs => {
  const { t } = useTranslation();

  return useMemo(
    () => getFormInputs({ canEdit, placedSections: getSections(t), t }),
    [canEdit, t]
  );
};
