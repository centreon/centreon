import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { act, fireEvent, screen } from '@testing-library/react';

import ThemeProvider from '../ThemeProvider';
import SnackbarProvider from './SnackbarProvider';
import useSnackbar from './useSnackbar';

const message = 'This is a message';

const Messages = (): JSX.Element => {
  const { closeMessages, showErrorMessage, showSuccessMessage } = useSnackbar();

  return (
    <>
      <button onClick={() => showErrorMessage(message)} type="button">
        Error
      </button>
      <button
        onClick={() => showErrorMessage(message, { persist: true })}
        type="button"
      >
        Persistent error
      </button>
      <button onClick={() => showSuccessMessage(message)} type="button">
        Success
      </button>
      <button onClick={closeMessages} type="button">
        Close messages
      </button>
    </>
  );
};

const click = (name: string): void => {
  fireEvent.click(screen.getByRole('button', { name }));
};

// One second at a time: closing a message takes several steps, and React only
// renders between two calls to `act`.
const wait = async (seconds: number): Promise<void> => {
  for (let second = 0; second < seconds; second += 1) {
    await act(() => rs.advanceTimersByTimeAsync(1000));
  }
};

const show = async (name: string): Promise<void> => {
  click(name);
  await wait(1);
};

describe('useSnackbar', () => {
  beforeEach(() => {
    expect.hasAssertions();
    rs.useFakeTimers();

    render(
      <ThemeProvider>
        <SnackbarProvider>
          <Messages />
        </SnackbarProvider>
      </ThemeProvider>
    );
  });

  afterEach(() => {
    rs.useRealTimers();
  });

  it('keeps an error longer than a success', async () => {
    await show('Success');
    expect(screen.getByText(message)).toBeVisible();
    await wait(7);
    expect(screen.queryByText(message)).not.toBeInTheDocument();

    await show('Error');
    await wait(12);
    expect(screen.getByText(message)).toBeVisible();
    await wait(5);
    expect(screen.queryByText(message)).not.toBeInTheDocument();
  });

  it('keeps a message while the pointer is over it', async () => {
    await show('Success');
    fireEvent.mouseOver(screen.getByRole('alert'));
    await wait(60);
    expect(screen.getByText(message)).toBeVisible();

    fireEvent.mouseOut(screen.getByRole('alert'));
    await wait(7);
    expect(screen.queryByText(message)).not.toBeInTheDocument();
  });

  it('closes a message when the window has lost the focus', async () => {
    await show('Success');
    fireEvent.blur(window);
    await wait(7);

    expect(screen.queryByText(message)).not.toBeInTheDocument();
  });

  it('keeps a persistent message until the messages are closed', async () => {
    await show('Persistent error');
    await wait(60);
    expect(screen.getByText(message)).toBeVisible();

    click('Close messages');
    await wait(3);
    expect(screen.queryByText(message)).not.toBeInTheDocument();
  });

  it('closes a persistent message with its close button', async () => {
    await show('Persistent error');
    fireEvent.click(
      screen.getByRole('alert').querySelector('button') as HTMLElement
    );
    await wait(3);

    expect(screen.queryByText(message)).not.toBeInTheDocument();
  });
});
