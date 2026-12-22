import { InputType, type SelectEntry } from '@centreon/ui';

import { optionalNamedEntityDecoder } from '../api/decoders';
import type { FieldBlock, NamedEntity, ResourceOptions } from '../models';
import { buildSelector } from '../selector';

// How the performance data of a service or a service template is graphed.
// On-premise only: its selector route exists on-premise only, and the cloud
// API refuses the field.
export const getGraphTemplateBlock = ({
  endpoint,
  label,
  resource: { baseEndpoint, idPrefix }
}: {
  endpoint: string;
  // Untranslated.
  label: string;
  resource: ResourceOptions;
}): FieldBlock<{ graphTemplate: NamedEntity | null }> => ({
  defaultValues: { graphTemplate: null },
  detailDecoders: {
    graphTemplate: optionalNamedEntityDecoder('Graph template')
  },
  detailKeyMap: { graphTemplate: 'graph_template' },
  getInputs: ({ t }) => ({
    graphTemplate: {
      connectedAutocomplete: buildSelector({
        baseEndpoint,
        endpoint,
        getOptionLabel: (option) => (option as SelectEntry)?.name,
        queryKey: `${idPrefix}-graph-template`
      }),
      dataTestId: `${idPrefix}-graph-template`,
      fieldName: 'graphTemplate',
      label: t(label),
      type: InputType.SingleConnectedAutocomplete
    }
  }),
  getSchema: () => ({}),
  isAvailable: ({ isCloudPlatform }) => !isCloudPlatform,
  toPayload: (values) => ({
    graph_template_id:
      (values.graphTemplate as NamedEntity | null | undefined)?.id ?? null
  })
});
