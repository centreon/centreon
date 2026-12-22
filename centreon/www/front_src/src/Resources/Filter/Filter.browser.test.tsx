import { SnackbarProvider } from '@centreon/ui';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';

import { labelSearch } from '../translatedLabels';
import Filter from '.';

// Long enough for React to stop an update chain: it allows 50 nested updates.
const longQuery =
  'type:service name:service_test state:acknowledged status:ok h.name:host';

const initialize = async (): Promise<HTMLInputElement> => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  render(
    <Provider store={createStore()}>
      <QueryClientProvider client={new QueryClient()}>
        <SnackbarProvider>
          <Filter />
        </SnackbarProvider>
      </QueryClientProvider>
    </Provider>
  );

  const input = (await screen.findByPlaceholderText(
    labelSearch
  )) as HTMLInputElement;
  input.focus();

  return input;
};

// Native events with only a microtask between two keys, faster than React
// renders the updates it schedules: `fireEvent` would flush them in `act`.
const typeFast = async (
  input: HTMLInputElement,
  text: string
): Promise<void> => {
  const setValue = Object.getOwnPropertyDescriptor(
    HTMLInputElement.prototype,
    'value'
  )?.set;

  for (let length = 1; length <= text.length; length += 1) {
    setValue?.call(input, text.slice(0, length));
    input.dispatchEvent(new InputEvent('input', { bubbles: true }));
    await Promise.resolve();
  }
};

describe('Resources filter: ', () => {
  it('accepts a long query typed fast', async () => {
    const errors: Array<string> = [];
    const collectError = (event: ErrorEvent): void => {
      errors.push(event.message);
    };
    window.addEventListener('error', collectError);

    const input = await initialize();
    await typeFast(input, longQuery);

    await waitFor(() => expect(input.value).toEqual(longQuery));
    window.removeEventListener('error', collectError);

    expect(errors).toEqual([]);
  });

  it('completes the criteria with the first suggestion on Enter', async () => {
    const input = await initialize();
    await typeFast(input, 'stat');

    await screen.findByText('status:');
    fireEvent.keyDown(input, { key: 'Enter' });

    await waitFor(() => expect(input.value).toEqual('state:'));
  });

  it('keeps the typed value on Enter when nothing is suggested for it', async () => {
    const input = await initialize();
    await typeFast(input, 'type:service name:service_test');

    fireEvent.keyDown(input, { key: 'Enter' });

    await waitFor(() =>
      expect(input.value.trim()).toEqual('type:service name:service_test')
    );
  });
});
