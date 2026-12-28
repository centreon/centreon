import {
  type Group,
  type InputProps,
  type InputPropsWithoutGroup,
  InputType
} from '@centreon/ui';

import type { FormikValues } from 'formik';
import { equals, isNil, isNotNil } from 'ramda';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getBlock,
  stackedColumns,
  threeColumnsFromWide,
  twoColumnsFromNarrow
} from '../../Configuration/ResourceForm/grid';
import { pollersEndpoint } from '../api/endpoints';
import { type AgentConfigurationForm, AgentType } from '../models';
import { getAgentTypes, getConnectionModes, hasCertificates } from '../options';
import {
  labelAgent,
  labelAgentType,
  labelCaCertificate,
  labelConfigurationServer,
  labelConnectionInitiated,
  labelEncryptionLevel,
  labelName,
  labelOTLPReceiver,
  labelParameters,
  labelPollers,
  labelPort,
  labelPrivateKey,
  labelPublicCertificate
} from '../translatedLabels';
import ConnectionInitiated from './ConnectionInitiated/ConnectionInitiated';
import { getDefaultConfiguration } from './defaultValues';
import EncryptionLevelWarning from './EncryptionLevelWarning';
import StoredErrors from './StoredErrors';

const isType =
  (type: AgentType) =>
  (values: FormikValues): boolean =>
    equals(values.type?.id, type);
const isTelegraf = isType(AgentType.Telegraf);
const isCMA = isType(AgentType.CMA);

const hasNoTLS = ({ connectionMode }: FormikValues): boolean =>
  !hasCertificates(connectionMode);

// The parameters depend on the type: a new one starts from its own defaults,
// with none of the errors of the former.
const changeType: InputProps['change'] = ({
  setTouched,
  setValues,
  value,
  values
}) => {
  const type = value as NonNullable<AgentConfigurationForm['type']>;

  setValues({
    ...values,
    configuration: getDefaultConfiguration(type.id),
    type
  });
  setTouched({}, false);
};

interface UseFormInputsState {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

export const useFormInputs = (): UseFormInputsState => {
  const { t } = useTranslation();

  return useMemo(() => {
    const getTextInput = (
      fieldName: string,
      label: string
    ): InputPropsWithoutGroup => ({
      fieldName,
      label: t(label),
      type: InputType.Text
    });

    const agentInputs: Array<InputPropsWithoutGroup> = [
      getBlock({
        className: threeColumnsFromWide,
        columns: [
          { ...getTextInput('name', labelName), required: true },
          {
            autocomplete: { options: getAgentTypes(t) },
            change: changeType,
            fieldName: 'type',
            getDisabled: ({ id }) => isNotNil(id),
            label: t(labelAgentType),
            required: true,
            type: InputType.SingleAutocomplete
          },
          {
            autocomplete: { options: getConnectionModes(t) },
            fieldName: 'connectionMode',
            label: t(labelEncryptionLevel),
            required: true,
            type: InputType.SingleAutocomplete
          }
        ],
        idPrefix: 'agent',
        name: 'identity'
      }),
      {
        custom: { Component: EncryptionLevelWarning },
        fieldName: 'encryptionLevelWarning',
        hideInput: (values) => isNil(values.type) || !hasNoTLS(values),
        label: 'encryptionLevelWarning',
        type: InputType.Custom
      }
    ];

    const parameterInputs: Array<InputPropsWithoutGroup> = [
      {
        additionalLabel: t(labelPollers),
        connectedAutocomplete: {
          additionalConditionParameters: [],
          chipColor: 'primary',
          customQueryParameters: [{ name: 'exclude_central', value: true }],
          endpoint: pollersEndpoint,
          filterKey: 'name'
        },
        fieldName: 'pollers',
        hideInput: ({ type }) => isNil(type),
        label: t(labelPollers),
        required: true,
        type: InputType.MultiConnectedAutocomplete
      },
      {
        ...getBlock({
          className: twoColumnsFromNarrow,
          columns: [
            getTextInput(
              'configuration.otelPublicCertificate',
              labelPublicCertificate
            ),
            getTextInput('configuration.otelCaCertificate', labelCaCertificate),
            getTextInput('configuration.otelPrivateKey', labelPrivateKey)
          ],
          idPrefix: 'telegraf',
          name: 'receiver',
          title: t(labelOTLPReceiver)
        }),
        hideInput: (values) => !isTelegraf(values) || hasNoTLS(values)
      },
      {
        ...getBlock({
          className: twoColumnsFromNarrow,
          columns: [
            {
              ...getTextInput('configuration.confServerPort', labelPort),
              required: true,
              text: { type: 'number' }
            },
            {
              ...getTextInput(
                'configuration.confCertificate',
                labelPublicCertificate
              ),
              hideInput: hasNoTLS
            },
            {
              ...getTextInput('configuration.confPrivateKey', labelPrivateKey),
              hideInput: hasNoTLS
            },
            {
              custom: { Component: StoredErrors },
              fieldName: 'storedErrors',
              label: 'storedErrors',
              type: InputType.Custom
            }
          ],
          idPrefix: 'telegraf',
          name: 'configurationProvider',
          title: t(labelConfigurationServer)
        }),
        hideInput: (values) => !isTelegraf(values)
      },
      {
        ...getBlock({
          className: stackedColumns,
          columns: [
            {
              custom: { Component: ConnectionInitiated },
              fieldName: 'connectionInitiated',
              label: 'connectionInitiated',
              type: InputType.Custom
            }
          ],
          idPrefix: 'cma',
          name: 'connection',
          title: t(labelConnectionInitiated)
        }),
        hideInput: (values) => !isCMA(values)
      }
    ];

    const inGroup =
      (label: string) =>
      (input: InputPropsWithoutGroup): InputProps => ({
        ...input,
        group: t(label)
      });

    return {
      groups: [
        { isDividerHidden: true, name: t(labelAgent), order: 1 },
        { isDividerHidden: true, name: t(labelParameters), order: 2 }
      ],
      inputs: [
        ...agentInputs.map(inGroup(labelAgent)),
        ...parameterInputs.map(inGroup(labelParameters))
      ]
    };
  }, [t]);
};
