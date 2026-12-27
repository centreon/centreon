import { ListingVariant, userAtom } from '@centreon/ui-context';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createStore, Provider } from 'jotai';
import { type ReactElement, useState } from 'react';

import DateTimePickerInput from './DateTimePickerInput';

const initialize = (): { getDate: () => Date } => {
  const store = createStore();
  store.set(userAtom, {
    alias: 'admin',
    canManageApiTokens: false,
    default_page: null,
    isExportButtonEnabled: true,
    locale: 'en_US',
    name: 'admin',
    timezone: 'Europe/Paris',
    use_deprecated_pages: false,
    user_interface_density: ListingVariant.compact
  });
  let lastDate = new Date('2026-10-05T10:00:00Z');

  const Picker = (): ReactElement => {
    const [date, setDate] = useState(lastDate);
    const [timezone, setTimezone] = useState<string>();

    return (
      <>
        <DateTimePickerInput
          changeDate={({ date: newDate }) => {
            lastDate = newDate;
            setDate(newDate);
          }}
          date={date}
          property="start"
          timezone={timezone}
        />
        <button onClick={() => setTimezone('America/New_York')} type="button">
          New York
        </button>
      </>
    );
  };

  render(
    <Provider store={store}>
      <Picker />
    </Provider>
  );

  return { getDate: () => lastDate };
};

describe('DateTimePickerInput: ', () => {
  it('keeps the day and the time while a year is typed', async () => {
    const { getDate } = initialize();

    const field = screen.getByRole('textbox');
    expect(field).toHaveValue('10/05/2026 12:00 PM');
    await userEvent.click(field);
    // a click selects the month: the year is two fields further
    await userEvent.keyboard('{ArrowRight}{ArrowRight}2025');

    await waitFor(() => expect(field).toHaveValue('10/05/2025 12:00 PM'));
    expect(getDate().toISOString()).toBe('2025-10-05T10:00:00.000Z');
  });

  it('shows the date typed in another timezone once it changes', async () => {
    const { getDate } = initialize();
    const field = screen.getByRole('textbox');
    await userEvent.click(field);
    await userEvent.keyboard('{ArrowRight}{ArrowRight}2025');
    await waitFor(() => expect(field).toHaveValue('10/05/2025 12:00 PM'));

    await userEvent.click(screen.getByRole('button', { name: 'New York' }));

    expect(screen.getByRole('textbox')).toHaveValue('10/05/2025 06:00 AM');
    expect(getDate().toISOString()).toBe('2025-10-05T10:00:00.000Z');
  });
});
