import { rstest } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps } from 'react';

import { labelAddAHost } from '../../../translatedLabels';
import AddButton from './AddButton';

const initialize = (
  props: Partial<ComponentProps<typeof AddButton>> = {}
): void => {
  render(<AddButton onAddItem={() => undefined} {...props} />);
};

const getButton = (): HTMLElement => screen.getByTestId(labelAddAHost);

describe('AddButton', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('renders the add button with correct text and icon', () => {
    initialize();

    expect(getButton()).toBeVisible();
    expect(getButton()).toHaveTextContent(labelAddAHost);
    expect(within(getButton()).getByTestId('AddCircleIcon')).toBeVisible();
  });

  it('calls onAddItem when button is clicked', async () => {
    const onAddItem = rstest.fn();
    initialize({ onAddItem });

    await userEvent.click(getButton());

    expect(onAddItem).toHaveBeenCalledTimes(1);
  });

  it('disables the button when addButtonDisabled is true', () => {
    initialize({ addButtonDisabled: true });

    expect(getButton()).toBeDisabled();
  });

  it('enables the button when addButtonDisabled is false', () => {
    initialize({ addButtonDisabled: false });

    expect(getButton()).toBeEnabled();
  });

  it('does not call onAddItem when disabled button is clicked', async () => {
    const onAddItem = rstest.fn();
    initialize({ addButtonDisabled: true, onAddItem });

    await userEvent.click(getButton(), { pointerEventsCheck: 0 });

    expect(onAddItem).not.toHaveBeenCalled();
  });

  it('has correct aria-label for accessibility', () => {
    initialize();

    expect(screen.getByRole('button', { name: labelAddAHost })).toBe(
      getButton()
    );
  });
});
