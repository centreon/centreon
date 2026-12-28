import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps } from 'react';

import Tabs from './Tabs';

const defaultProps = {
  children: [
    <div data-testid="tab1-content" key="tab1">
      Tab 1 Content
    </div>,
    <div data-testid="tab2-content" key="tab2">
      Tab 2 Content
    </div>,
    <div data-testid="tab3-content" key="tab3">
      Tab 3 Content
    </div>
  ],
  defaultTab: 'tab1',
  tabs: [
    { ariaLabel: 'Tab 1', label: 'Tab 1', value: 'tab1' },
    { ariaLabel: 'Tab 2', label: 'Tab 2', value: 'tab2' },
    { ariaLabel: 'Tab 3', label: 'Tab 3', value: 'tab3' }
  ]
};

const initialize = (props: Partial<ComponentProps<typeof Tabs>> = {}): void => {
  render(<Tabs {...defaultProps} {...props} />);
};

const expectSelectedTabs = (selection: Array<boolean>): void => {
  expect(
    screen
      .getAllByRole('tab')
      .map((tab) => tab.getAttribute('aria-selected') === 'true')
  ).toEqual(selection);
};

describe('Tabs', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('renders all tabs correctly', () => {
    initialize();

    expect(
      screen.getAllByRole('tab').map(({ textContent }) => textContent)
    ).toEqual(['Tab 1', 'Tab 2', 'Tab 3']);
  });

  it('displays the default tab as selected', () => {
    initialize();

    expectSelectedTabs([true, false, false]);
  });

  it('changes tab when clicked', async () => {
    initialize();

    await userEvent.click(screen.getByRole('tab', { name: 'Tab 2' }));

    expectSelectedTabs([false, true, false]);
  });

  it('renders with different default tab', () => {
    initialize({ defaultTab: 'tab2' });

    expectSelectedTabs([false, true, false]);
  });

  it('applies correct aria-label to tabs', () => {
    initialize();

    expect(
      screen.getAllByRole('tab').map((tab) => tab.getAttribute('aria-label'))
    ).toEqual(['Tab 1', 'Tab 2', 'Tab 3']);
  });

  it('renders with JSX element labels', () => {
    initialize({
      defaultTab: 'custom1',
      tabs: [
        { label: <span>Custom Tab 1</span>, value: 'custom1' },
        { label: <span>Custom Tab 2</span>, value: 'custom2' }
      ]
    });

    expect(
      screen.getAllByRole('tab').map(({ textContent }) => textContent)
    ).toEqual(['Custom Tab 1', 'Custom Tab 2']);
  });

  it('passes through additional tabList props', () => {
    initialize({
      tabList: { 'data-testid': 'custom-tabs' } as ComponentProps<
        typeof Tabs
      >['tabList']
    });

    expect(screen.getByTestId('custom-tabs')).toBeVisible();
  });

  it('maintains tab state across multiple clicks', async () => {
    initialize();

    await userEvent.click(screen.getByRole('tab', { name: 'Tab 3' }));
    expectSelectedTabs([false, false, true]);

    await userEvent.click(screen.getByRole('tab', { name: 'Tab 1' }));
    expectSelectedTabs([true, false, false]);
  });

  it('renders children within TabContext', () => {
    initialize();

    expect(screen.getByTestId('tab1-content')).toBeInTheDocument();
    expect(screen.getByTestId('tab2-content')).toBeInTheDocument();
    expect(screen.getByTestId('tab3-content')).toBeInTheDocument();
  });
});
