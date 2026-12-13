import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { hostChoicesDecoder, serviceChoicesDecoder } from '../api/decoders';
import {
  commentHostsEndpoint,
  commentServicesEndpoint,
  monitoringBaseEndpoint
} from '../api/endpoints';
import { usePermissions } from '../hooks/usePermissions';
import {
  labelComment,
  labelCommentText,
  labelKeepOnRestart,
  labelSelectHosts,
  labelSelectServices
} from '../translatedLabels';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

const selector = (endpoint: string, decoder: unknown, queryKey: string) => ({
  additionalConditionParameters: [],
  baseEndpoint: monitoringBaseEndpoint,
  chipColor: 'primary',
  customQueryParameters: [],
  decoder,
  endpoint,
  filterKey: 'name',
  limitTags: 10,
  queryKey,
  useNewAPIFormat: true
});

export const useFormInputs = (): FormInputs => {
  const { t } = useTranslation();
  const { canCommentHosts, canCommentServices } = usePermissions();

  // One group, its title only for assistive technologies: the medium modal
  // holds a single column of fields, without visible sections.
  const group = t(labelComment);

  // A user commenting only hosts, or only services, is not offered the other kind.
  const resourceInputs: Array<InputProps> = [
    ...(canCommentHosts
      ? [
          {
            connectedAutocomplete: selector(
              commentHostsEndpoint,
              hostChoicesDecoder,
              'comment-form-hosts'
            ),
            dataTestId: labelSelectHosts,
            fieldName: 'hosts',
            group,
            label: t(labelSelectHosts),
            type: InputType.MultiConnectedAutocomplete
          } as InputProps
        ]
      : []),
    ...(canCommentServices
      ? [
          {
            connectedAutocomplete: selector(
              commentServicesEndpoint,
              serviceChoicesDecoder,
              'comment-form-services'
            ),
            dataTestId: labelSelectServices,
            fieldName: 'services',
            group,
            label: t(labelSelectServices),
            type: InputType.MultiConnectedAutocomplete
          } as InputProps
        ]
      : [])
  ];

  return {
    groups: [
      {
        isDividerHidden: true,
        name: group,
        order: 1,
        titleAttributes: { className: 'sr-only' }
      }
    ],
    inputs: [
      ...resourceInputs,
      {
        dataTestId: labelCommentText,
        fieldName: 'text',
        group,
        label: t(labelCommentText),
        required: true,
        text: { multilineRows: 4 },
        type: InputType.Text
      },
      {
        dataTestId: labelKeepOnRestart,
        fieldName: 'persistent',
        group,
        label: t(labelKeepOnRestart),
        type: InputType.Checkbox
      }
    ]
  };
};
