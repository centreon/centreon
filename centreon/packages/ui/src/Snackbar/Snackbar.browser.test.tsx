import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import ThemeProvider from '../ThemeProvider';
import SnackbarProvider from './SnackbarProvider';
import useSnackbar from './useSnackbar';

const labelShow = 'Show';

const ShowMessage = ({ message }: { message: string }): JSX.Element => {
  const { showErrorMessage } = useSnackbar();

  return (
    <button onClick={() => showErrorMessage(message)} type="button">
      {labelShow}
    </button>
  );
};

const showMessage = async (message: string): Promise<HTMLElement> => {
  render(
    <ThemeProvider>
      <SnackbarProvider>
        <ShowMessage message={message} />
      </SnackbarProvider>
    </ThemeProvider>
  );

  await userEvent.click(screen.getByRole('button', { name: labelShow }));

  return screen.findByRole('alert');
};

describe('Snackbar', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it.each([
    { length: 'short', message: 'Failed' },
    { length: 'long', message: 'The request failed on the server. '.repeat(3) }
  ])('centers a $length message in the page', async ({ message }) => {
    const { left, width } = (
      await showMessage(message)
    ).getBoundingClientRect();

    expect(left + width / 2).toBeCloseTo(
      document.documentElement.clientWidth / 2,
      0
    );
  });
});
