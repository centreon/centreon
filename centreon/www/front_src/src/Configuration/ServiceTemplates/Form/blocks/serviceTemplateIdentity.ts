import { InputType } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';
import type { ObjectShape } from 'yup';

import { getBlock } from '../../../ResourceForm/grid';
import type { FieldBlock, ResourceOptions } from '../../../ResourceForm/models';
import {
  getServiceNameSchema,
  normalizeServiceName
} from '../../../ResourceForm/serviceName';
import {
  labelAlias,
  labelName,
  labelServiceTemplateBasicInformation
} from '../../translatedLabels';

interface ServiceTemplateIdentityDetail {
  alias: string;
  name: string;
}

// The name and alias of one template, both following the service name rules.
// The name is unique, which the server alone can tell (409 on the name); the
// alias is not.
export const getServiceTemplateIdentityBlock = ({
  resource: { idPrefix }
}: {
  resource: ResourceOptions;
}): FieldBlock<ServiceTemplateIdentityDetail> => ({
  defaultValues: { alias: '', name: '' },
  detailDecoders: {
    // Required, but `skip_null_values` would drop one a legacy template left
    // empty: it then opens on an empty alias, to be filled before saving.
    alias: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)).map(
      (value) => value ?? ''
    ),
    name: JsonDecoder.string
  },
  // Name and alias belong to one template: a mass change has neither.
  getInputs: ({ isMassChange, t }) =>
    isMassChange
      ? {}
      : {
          basicInformation: getBlock({
            // As the host template form: the design's four-column identity
            // row, two of its fields removed.
            className: 'grid-cols-4',
            columns: [
              {
                dataTestId: `${idPrefix}-name`,
                fieldName: 'name',
                label: t(labelName),
                required: true,
                type: InputType.Text
              },
              {
                dataTestId: `${idPrefix}-alias`,
                fieldName: 'alias',
                label: t(labelAlias),
                required: true,
                type: InputType.Text
              }
            ],
            idPrefix,
            name: 'basic-information',
            title: t(labelServiceTemplateBasicInformation)
          })
        },
  getSchema: ({ isMassChange, t }): ObjectShape =>
    isMassChange
      ? {}
      : {
          alias: getServiceNameSchema({ label: labelAlias, t }),
          name: getServiceNameSchema({ label: labelName, t })
        },
  toPayload: (values) => {
    const { alias, name } = values as { alias?: string; name?: string };

    return {
      alias: normalizeServiceName(alias),
      name: normalizeServiceName(name)
    };
  }
});
