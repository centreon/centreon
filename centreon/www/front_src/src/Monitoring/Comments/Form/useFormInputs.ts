import { type Group, type InputProps, InputType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  namedChoicesDecoder,
  serviceChoicesDecoder
} from '../../shared/api/decoders';
import { connectedSelector } from '../../shared/Form/connectedSelector';
import {
  labelComment,
  labelHosts,
  labelServices
} from '../../shared/translatedLabels';
import {
  commentHostsEndpoint,
  commentServicesEndpoint
} from '../api/endpoints';
import { usePermissions } from '../hooks/usePermissions';
import { labelKeepOnRestart } from '../translatedLabels';

interface FormInputs {
  groups: Array<Group>;
  inputs: Array<InputProps>;
}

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
            connectedAutocomplete: connectedSelector(
              commentHostsEndpoint,
              namedChoicesDecoder,
              'comment-form-hosts'
            ),
            dataTestId: labelHosts,
            fieldName: 'hosts',
            group,
            label: t(labelHosts),
            type: InputType.MultiConnectedAutocomplete
          } as InputProps
        ]
      : []),
    ...(canCommentServices
      ? [
          {
            connectedAutocomplete: connectedSelector(
              commentServicesEndpoint,
              serviceChoicesDecoder,
              'comment-form-services'
            ),
            dataTestId: labelServices,
            fieldName: 'services',
            group,
            label: t(labelServices),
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
        dataTestId: labelComment,
        fieldName: 'text',
        group,
        label: t(labelComment),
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
