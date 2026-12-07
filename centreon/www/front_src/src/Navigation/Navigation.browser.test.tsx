import { render } from '@test-setup/render';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter, useLocation } from 'react-router';

import routeMap from '../reactRoutes/routeMap';
import Navigation from '.';
import type NavigationModel from './models';
import navigationAtom, {
  isNavigationPopoverOpenAtom,
  isSidebarOpenAtom
} from './navigationAtoms';
import menuData from './tests/menuData.json';
import {
  labelCentreonLogo,
  labelCollapseMenu,
  labelExpandMenu
} from './translatedLabels';

const storageKey = 'centreon-navigation-menu-open';

const Location = (): ReactElement => {
  const { pathname, search } = useLocation();

  return <output data-testid="location">{`${pathname}${search}`}</output>;
};

const renderNavigation = (
  location = '/monitoring/resources'
): ReturnType<typeof createStore> & { unmount: () => void } => {
  const store = createStore();
  store.set(navigationAtom, menuData as unknown as NavigationModel);

  const { unmount } = render(
    <Provider store={store}>
      <MemoryRouter initialEntries={[location]}>
        <Navigation />
        <Location />
      </MemoryRouter>
    </Provider>
  );

  return Object.assign(store, { unmount });
};

const getLogoViewBox = (): string | null | undefined =>
  screen
    .getByRole('button', { name: labelCentreonLogo })
    .querySelector('svg')
    ?.getAttribute('viewBox');

describe('Navigation', () => {
  beforeAll(async () => {
    await i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  });

  beforeEach(() => {
    expect.hasAssertions();
    localStorage.removeItem(storageKey);
  });

  it('highlights the entry of the displayed React page', () => {
    renderNavigation('/monitoring/resources');

    expect(screen.getByRole('button', { name: 'Monitoring' })).toHaveAttribute(
      'data-selected',
      'true'
    );
    expect(
      screen.getByRole('button', { name: 'Configuration' })
    ).toHaveAttribute('data-selected', 'false');
  });

  it('highlights the entry of the displayed legacy page', () => {
    renderNavigation('/main.php?p=60101');

    expect(
      screen.getByRole('button', { name: 'Configuration' })
    ).toHaveAttribute('data-selected', 'true');
    expect(screen.getByRole('button', { name: 'Monitoring' })).toHaveAttribute(
      'data-selected',
      'false'
    );
  });

  it('renders the pages as links', async () => {
    renderNavigation();

    await userEvent.click(screen.getByRole('button', { name: 'Monitoring' }));

    const popover = await screen.findByRole('region', { name: 'Monitoring' });

    expect(
      within(popover).getByRole('link', { name: 'Resources Status' })
    ).toHaveAttribute('href', '/monitoring/resources');
  });

  it('opens the About page when the logo is clicked', async () => {
    renderNavigation();

    await userEvent.click(
      screen.getByRole('button', { name: labelCentreonLogo })
    );

    expect(await screen.findByTestId('location')).toHaveTextContent(
      routeMap.about
    );
  });

  it('toggles the panel, with the full logo when open, and saves its state', async () => {
    const store = renderNavigation();
    const miniLogoViewBox = getLogoViewBox();

    await userEvent.click(
      screen.getByRole('button', { name: labelExpandMenu })
    );

    expect(
      await screen.findByRole('button', { name: labelCollapseMenu })
    ).toBeVisible();
    expect(getLogoViewBox()).not.toBe(miniLogoViewBox);
    expect(store.get(isSidebarOpenAtom)).toBe(true);
    expect(localStorage.getItem(storageKey)).toBe('true');
  });

  it('renders the saved open panel from the first render', () => {
    localStorage.setItem(storageKey, 'true');

    renderNavigation();

    expect(
      screen.getByRole('button', { name: labelCollapseMenu })
    ).toBeVisible();
  });

  it('reports the open popover, and resets it when the menu unmounts', async () => {
    const store = renderNavigation();

    await userEvent.click(screen.getByRole('button', { name: 'Monitoring' }));

    await waitFor(() => {
      expect(store.get(isNavigationPopoverOpenAtom)).toBe(true);
    });

    store.unmount();

    expect(store.get(isNavigationPopoverOpenAtom)).toBe(false);
  });
});
