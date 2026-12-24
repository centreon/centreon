import { InputType } from '@centreon/ui';

import type { TFunction } from 'i18next';
import { object } from 'yup';

import type { PlatformContext } from '../models';
import { labelRequired } from '../translatedLabels';
import { getTemplateBlock } from './template';

const t = ((label: string) => label) as unknown as TFunction;

const resource = { baseEndpoint: './api', idPrefix: 'resource-form' };

const getBlockErrors = async (
  block: ReturnType<typeof getTemplateBlock>,
  context: PlatformContext,
  values: object
): Promise<Array<string>> => {
  try {
    await object(block.getSchema({ ...context, t })).validate(values);

    return [];
  } catch (error) {
    return (error as { errors: Array<string> }).errors;
  }
};

const noTemplate = { template: null };

describe('getTemplateBlock', () => {
  const optional = getTemplateBlock({
    endpoint: '/templates',
    label: 'Template',
    payloadKey: 'template_id',
    resource
  });
  const requiredOnCloud = getTemplateBlock({
    endpoint: '/templates',
    isRequired: ({ isCloudPlatform }) => isCloudPlatform,
    label: 'Template',
    payloadKey: 'template_id',
    resource
  });

  it('requires a template only where the resource says so', async () => {
    expect(
      await getBlockErrors(optional, { isCloudPlatform: true }, noTemplate)
    ).toEqual([]);
    expect(
      await getBlockErrors(
        requiredOnCloud,
        { isCloudPlatform: false },
        noTemplate
      )
    ).toEqual([]);
    expect(
      await getBlockErrors(
        requiredOnCloud,
        { isCloudPlatform: true },
        noTemplate
      )
    ).toEqual([labelRequired]);
  });

  it('marks the field required where the template is', () => {
    const getRequired = (context: PlatformContext): unknown =>
      requiredOnCloud.getInputs({ ...context, t }).templates?.grid?.columns[0]
        ?.required;

    expect(getRequired({ isCloudPlatform: true })).toBe(true);
    expect(getRequired({ isCloudPlatform: false })).toBe(false);
  });

  it('sends the picked template under the resource key', () => {
    expect(
      optional.toPayload(
        { template: { id: 4, name: 'generic' } },
        { isCloudPlatform: false }
      )
    ).toEqual({ template_id: 4 });
    expect(
      optional.toPayload({ template: null }, { isCloudPlatform: false })
    ).toEqual({ template_id: null });
  });

  it('renders the plain selector unless given a component of its own', () => {
    const Component = (): null => null;
    const getColumn = (block: ReturnType<typeof getTemplateBlock>) =>
      block.getInputs({ isCloudPlatform: false, t }).templates?.grid
        ?.columns[0];

    expect(getColumn(optional)?.type).toBe(
      InputType.SingleConnectedAutocomplete
    );

    const column = getColumn(
      getTemplateBlock({
        Component,
        endpoint: '/templates',
        label: 'Template',
        payloadKey: 'template_id',
        resource
      })
    );

    expect(column?.type).toBe(InputType.Custom);
    expect(column?.custom?.Component).toBe(Component);
    // The same field, under the same test id.
    expect(column?.fieldName).toBe('template');
    expect(column?.dataTestId).toBe('resource-form-template');
  });

  it('is left out of a mass change', () => {
    expect(
      optional.isAvailable?.({ isCloudPlatform: false, isMassChange: true })
    ).toBe(false);
  });
});
