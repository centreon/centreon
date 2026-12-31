import {
  type InputPropsWithoutGroup,
  InputType,
  type SelectEntry
} from '@centreon/ui';

import type { ComponentType } from 'react';
import { number, object, string } from 'yup';

import { optionalNamedEntityDecoder } from '../api/decoders';
import { getBlock } from '../grid';
import type {
  FieldBlock,
  NamedEntity,
  PlatformContext,
  ResourceOptions
} from '../models';
import { buildSelector } from '../selector';
import { labelRequired } from '../translatedLabels';

interface TemplateDetail {
  template: NamedEntity | null;
}

const templateSchema = object({ id: number(), name: string() }).nullable();

// The one template a service or a service template inherits from directly (a
// host has a list). A mass change does not move it, so the block is left out
// of one.
export const getTemplateBlock = ({
  Component,
  endpoint,
  isRequired = () => false,
  label,
  payloadKey,
  resource: { baseEndpoint, idPrefix }
}: {
  // Renders the field in place of the plain selector, given the same props,
  // such as a selector that leaves the edited template out. Off by default.
  Component?: ComponentType<InputPropsWithoutGroup>;
  // The selector of the templates to pick from.
  endpoint: string;
  // Where the API refuses a resource without one, such as a service on a
  // cloud platform.
  isRequired?: (context: PlatformContext) => boolean;
  // Untranslated.
  label: string;
  payloadKey: string;
  resource: ResourceOptions;
}): FieldBlock<TemplateDetail> => ({
  defaultValues: { template: null },
  detailDecoders: { template: optionalNamedEntityDecoder('Template') },
  getInputs: (context) => ({
    templates: getBlock({
      columns: [
        {
          connectedAutocomplete: buildSelector({
            baseEndpoint,
            endpoint,
            getOptionLabel: (option) => (option as SelectEntry)?.name,
            queryKey: `${idPrefix}-template`
          }),
          dataTestId: `${idPrefix}-template`,
          fieldName: 'template',
          label: context.t(label),
          required: isRequired(context),
          ...(Component
            ? { custom: { Component }, type: InputType.Custom }
            : { type: InputType.SingleConnectedAutocomplete })
        }
      ],
      idPrefix,
      name: 'template'
    })
  }),
  getSchema: (context) => ({
    template: isRequired(context)
      ? templateSchema.required(context.t(labelRequired))
      : templateSchema
  }),
  isAvailable: ({ isMassChange }) => !isMassChange,
  toPayload: (values) => {
    const { template } = values as { template?: NamedEntity | null };

    return { [payloadKey]: template?.id ?? null };
  }
});
