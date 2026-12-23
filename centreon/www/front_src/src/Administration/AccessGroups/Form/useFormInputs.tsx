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
  accessGroupsBaseEndpoint,
  actionAccessesEndpoint,
  contactGroupsEndpoint,
  contactsEndpoint,
  menuAccessesEndpoint,
  resourceAccessesEndpoint
} from '../api/endpoints';
import type { FormValues } from '../models';
import {
  labelActionAccesses,
  labelAlias,
  labelAuthorizations,
  labelContactGroups,
  labelContacts,
  labelGeneralInformation,
  labelMembers,
  labelMenuAccesses,
  labelName,
  labelResourceAccesses
} from '../translatedLabels';
import AdministratorsHint from './AdministratorsHint';

const idPrefix = 'access-group-form';

const getText = (
  fieldName: keyof FormValues,
  label: string
): InputPropsWithoutGroup => ({
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  label,
  required: true,
  type: InputType.Text
});

const getLinks = (
  fieldName: keyof FormValues,
  label: string,
  endpoint: string
): InputPropsWithoutGroup => ({
  connectedAutocomplete: buildSelector({
    baseEndpoint: accessGroupsBaseEndpoint,
    chipColor: 'primary',
    endpoint,
    queryKey: `${idPrefix}-${fieldName}`
  }),
  dataTestId: `${idPrefix}-${fieldName}`,
  fieldName,
  label,
  type: InputType.MultiConnectedAutocomplete
});

const getSections = (t: TFunction) => [
  {
    inputs: [
      getBlock({
        className: twoColumnsFromNarrow,
        columns: [
          getText('name', t(labelName)),
          getText('alias', t(labelAlias))
        ],
        idPrefix,
        name: 'identity'
      })
    ],
    label: labelGeneralInformation,
    order: 1
  },
  {
    inputs: [
      getBlock({
        className: twoColumnsFromNarrow,
        columns: [
          getBlock({
            columns: [
              getLinks('contacts', t(labelContacts), contactsEndpoint),
              {
                custom: { Component: AdministratorsHint },
                fieldName: 'administrators-hint',
                label: 'administrators-hint',
                type: InputType.Custom
              }
            ],
            idPrefix,
            name: 'contacts-block'
          }),
          getLinks(
            'contactGroups',
            t(labelContactGroups),
            contactGroupsEndpoint
          )
        ],
        idPrefix,
        name: 'members'
      })
    ],
    label: labelMembers,
    order: 2
  },
  {
    inputs: [
      getLinks(
        'resourceAccesses',
        t(labelResourceAccesses),
        resourceAccessesEndpoint
      ),
      getLinks('menuAccesses', t(labelMenuAccesses), menuAccessesEndpoint),
      getLinks('actionAccesses', t(labelActionAccesses), actionAccessesEndpoint)
    ],
    label: labelAuthorizations,
    order: 3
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
