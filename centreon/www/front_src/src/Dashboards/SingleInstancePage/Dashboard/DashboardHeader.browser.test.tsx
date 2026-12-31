import { TestQueryProvider } from '@centreon/ui';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter, Route, Routes } from 'react-router';

import { dashboardPropertiesDraftAtom } from './atoms';
import DashboardTitle from './components/DashboardTitle';
import HeaderActions from './components/HeaderActions';
import HeaderButton from './components/HeaderButton';
import { labelDescription, labelName } from './translatedLabels';

const labelAction = 'Action';

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

const initializeActions = (props: {
  isEditing: boolean;
  isFullscreen: boolean;
}): void => {
  render(
    <HeaderActions {...props}>
      <HeaderButton aria-label={labelAction} />
    </HeaderActions>
  );
};

const expectOpacity = (opacity: string): Promise<void> =>
  waitFor(() =>
    expect(getComputedStyle(screen.getByTestId('header-actions')).opacity).toBe(
      opacity
    )
  );

describe('Dashboard header actions', () => {
  beforeEach(() => {
    expect.hasAssertions();
    // A mouse: the row can be revealed on hover.
    expect(
      window.matchMedia('(hover: hover) and (pointer: fine)').matches
    ).toBe(true);
  });

  it('are visible, round and without a frame out of fullscreen', async () => {
    initializeActions({ isEditing: false, isFullscreen: false });

    await expectOpacity('1');

    const button = screen.getByRole('button', { name: labelAction });
    const { height, width } = button.getBoundingClientRect();

    expect([width, height]).toEqual([32, 32]);
    expect(getComputedStyle(button).borderTopWidth).toBe('0px');
    expect(
      Number.parseFloat(getComputedStyle(button).borderRadius)
    ).toBeGreaterThanOrEqual(16);
  });

  // Revealed on hover too: synthetic events do not set the :hover state.
  it('are hidden in fullscreen', async () => {
    initializeActions({ isEditing: false, isFullscreen: true });

    await expectOpacity('0');
  });

  it('are shown in fullscreen when focused with the keyboard', async () => {
    initializeActions({ isEditing: false, isFullscreen: true });

    await expectOpacity('0');

    await userEvent.tab();

    expect(screen.getByRole('button', { name: labelAction })).toHaveFocus();
    await expectOpacity('1');
  });

  it('stay visible in fullscreen while editing', async () => {
    initializeActions({ isEditing: true, isFullscreen: true });

    await expectOpacity('1');
  });
});

const longName = 'Production network infrastructure status overview';
const longDescription = 'A long description of what the dashboard displays';

interface TitleProps {
  description?: string;
  isEditable?: boolean;
  name?: string;
  width?: number;
}

const initializeTitle = ({
  description = 'Description of the dashboard',
  isEditable = false,
  name = 'My dashboard',
  width = 900
}: TitleProps): ReturnType<typeof createStore> => {
  const store = createStore();

  render(
    <TestQueryProvider>
      <Provider store={store}>
        <MemoryRouter initialEntries={['/home/dashboards/library/1']}>
          <Routes>
            <Route
              element={
                <div data-testid="title" style={{ display: 'flex', width }}>
                  <DashboardTitle
                    description={description}
                    isEditable={isEditable}
                    name={name}
                  />
                </div>
              }
              path="/home/dashboards/:layout/:dashboardId"
            />
          </Routes>
        </MemoryRouter>
      </Provider>
    </TestQueryProvider>
  );

  return store;
};

const isTruncated = (element: HTMLElement): boolean =>
  element.scrollWidth > element.clientWidth;

const editName = async (value: string): Promise<void> => {
  await userEvent.click(screen.getByRole('button', { name: /^Name/ }));
  await userEvent.clear(screen.getByLabelText(labelName));
  if (value) {
    await userEvent.type(screen.getByLabelText(labelName), value);
  }
};

describe('Dashboard header title', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('is shortened on a narrow page', () => {
    initializeTitle({ name: longName, width: 300 });

    const title = screen.getByText(longName);

    expect(isTruncated(title)).toBe(true);
    expect(title.getBoundingClientRect().right).toBeLessThanOrEqual(
      screen.getByTestId('title').getBoundingClientRect().right
    );
  });

  it('gives its room to the title before the description', () => {
    initializeTitle({ description: longDescription, width: 300 });

    expect(isTruncated(screen.getByText('My dashboard'))).toBe(false);
    expect(isTruncated(screen.getByText(longDescription))).toBe(true);
  });

  it('cannot be edited out of the edition mode', () => {
    initializeTitle({});

    expect(screen.getByText('My dashboard')).toBeVisible();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('keeps a new name until the dashboard is saved', async () => {
    const store = initializeTitle({ isEditable: true });

    await editName('Renamed{Enter}');

    expect(
      await screen.findByRole('button', { name: 'Name: Renamed' })
    ).toHaveFocus();
    expect(store.get(dashboardPropertiesDraftAtom)).toEqual({
      dashboardId: '1',
      properties: { name: 'Renamed' }
    });
  });

  it('restores the name when Escape is pressed', async () => {
    const store = initializeTitle({ isEditable: true });

    await editName('Renamed{Escape}');

    expect(
      await screen.findByRole('button', { name: 'Name: My dashboard' })
    ).toBeVisible();
    expect(store.get(dashboardPropertiesDraftAtom)?.properties).toEqual({});
  });

  it('keeps a name that is too short in its field', async () => {
    initializeTitle({ isEditable: true });

    await editName('ab{Enter}');

    expect(screen.getByLabelText(labelName)).toHaveValue('ab');
    expect(screen.getByLabelText(labelName)).toBeInvalid();
  });

  it('offers to add a description when there is none', async () => {
    const store = initializeTitle({ description: '', isEditable: true });

    await userEvent.click(
      screen.getByRole('button', { name: labelDescription })
    );
    await userEvent.type(
      screen.getByLabelText(labelDescription),
      'Paris{Enter}'
    );

    expect(store.get(dashboardPropertiesDraftAtom)?.properties).toEqual({
      description: 'Paris'
    });
  });
});
