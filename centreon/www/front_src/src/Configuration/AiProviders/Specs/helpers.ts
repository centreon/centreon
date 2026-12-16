import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import { labelAdd } from '../../ConfigurationBase/translatedLabels';
import {
  labelApiToken,
  labelDefaultModel,
  labelDescription,
  labelFastModel,
  labelName,
  labelReasoning,
  labelReasoningMinimal,
  labelReasoningModelDefault,
  labelType
} from '../translatedLabels';
import initialize from './initialize';

// A request of the AI providers API goes straight to the new kernel: under
// /api, with no API version in the path.
export const expectNewKernelRequest = (url: URL, path: string): void => {
  expect(url.pathname.endsWith(`/api${path}`)).toBe(true);
  expect(url.pathname).not.toContain('latest');
};

export const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAiProviders');
};

export const openCreationForm = async (): Promise<void> => {
  await initializeListing();

  await userEvent.click(await screen.findByRole('button', { name: labelAdd }));
};

// opens provider 1 from the listing and waits for its details
export const openProvider = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  await initializeListing(props);

  await userEvent.click(await screen.findByText('Anthropic production'));

  await waitForRequest('@getAiProvider');
};

export const getPanel = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.content);

// A field is found by its label; a required one adds an asterisk to it.
const hasLabel = (label: string) => (content: string) =>
  content.replace(/\s*\*$/, '').trim() === label;

// An open dropdown is labelled by the field too: only the input is wanted.
const isInput = (element: HTMLElement): boolean =>
  element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement;

export const getField = async (label: string): Promise<HTMLInputElement> => {
  const fields = await screen.findAllByLabelText(hasLabel(label));

  return fields.find(isInput) as HTMLInputElement;
};

export const getName = (): Promise<HTMLInputElement> => getField(labelName);

export const getDescription = (): Promise<HTMLInputElement> =>
  getField(labelDescription);

export const getApiToken = (): Promise<HTMLInputElement> =>
  getField(labelApiToken);

export const getSaveButton = (): HTMLElement | null =>
  screen.queryByTestId(panelDataTestIds.save);

// the provider type is a dropdown: open it, then pick the option by its label
export const selectType = async (type: string): Promise<void> => {
  await userEvent.click(await getField(labelType));
  await userEvent.click(await screen.findByRole('option', { name: type }));
  await waitFor(async () =>
    expect(await getField(labelType)).toHaveValue(type)
  );
};

export const replaceValue = async (
  input: HTMLElement,
  value: string
): Promise<void> => {
  await userEvent.clear(input);
  await userEvent.type(input, value);
};

// the form validates asynchronously (the name lookup is debounced): the save
// button is enabled once it is done
export const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled(), {
    timeout: 3000
  });

  await userEvent.click(getSaveButton() as HTMLElement);
};

export const queryAllFields = async (
  label: string
): Promise<Array<HTMLElement>> =>
  within(await getPanel())
    .queryAllByLabelText(hasLabel(label))
    .filter(isInput);

// The reasoning settings of the form: the default model's, then the fast
// model's when there is one.
type ReasoningSetting = 'default' | 'fast';

const modelLabels: Record<ReasoningSetting, string> = {
  default: labelDefaultModel,
  fast: labelFastModel
};

// The group of a model: the nearest ancestor of its field that does not hold
// the other model's field.
const getModelGroup = async (
  setting: ReasoningSetting
): Promise<HTMLElement> => {
  const otherSetting = setting === 'default' ? 'fast' : 'default';
  const other = await getField(modelLabels[otherSetting]);

  let group: HTMLElement = await getField(modelLabels[setting]);

  while (group.parentElement && !group.parentElement.contains(other)) {
    group = group.parentElement;
  }

  return group;
};

export const queryReasoning = async (
  setting: ReasoningSetting
): Promise<HTMLElement | null> =>
  within(await getModelGroup(setting)).queryByRole('combobox', {
    name: labelReasoning
  });

export const getReasoning = async (
  setting: ReasoningSetting
): Promise<HTMLElement> =>
  within(await getModelGroup(setting)).findByRole('combobox', {
    name: labelReasoning
  });

export const reasoningLabels = {
  default: labelReasoningModelDefault,
  minimal: labelReasoningMinimal
};

export const expectReasoning = (
  setting: ReasoningSetting,
  value: keyof typeof reasoningLabels
): Promise<void> =>
  waitFor(async () =>
    expect(await getReasoning(setting)).toHaveTextContent(
      reasoningLabels[value]
    )
  );

// a reasoning setting is a select: open it, then pick the option by its label
export const selectReasoning = async (
  setting: ReasoningSetting,
  option: string
): Promise<void> => {
  await userEvent.click(await getReasoning(setting));
  await userEvent.click(await screen.findByRole('option', { name: option }));
  await waitFor(() =>
    expect(screen.queryByRole('option', { name: option })).toBeNull()
  );
};

// The note under the connection test: its warning, or what the test could not
// check.
export const findConnectionNote = async (): Promise<HTMLElement> =>
  within(await getPanel()).findByRole('status');

export const queryConnectionNote = async (): Promise<HTMLElement | null> =>
  within(await getPanel()).queryByRole('status');
