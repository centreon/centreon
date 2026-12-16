import { rs } from '@rstest/core';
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

// The menu of a user allowed to see the About page.
const menuDataWithAbout = {
  ...menuData,
  result: [
    ...menuData.result,
    {
      children: [
        {
          groups: [],
          is_react: true,
          label: 'About',
          options: null,
          page: '506',
          show: true,
          url: '/administration/about'
        }
      ],
      is_react: false,
      label: 'Administration',
      page: '5',
      show: true,
      url: null
    }
  ]
};

const renderNavigation = (
  location = '/monitoring/resources',
  navigation: object = menuData
): ReturnType<typeof createStore> & { unmount: () => void } => {
  const store = createStore();
  store.set(navigationAtom, navigation as unknown as NavigationModel);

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
    .getByLabelText(labelCentreonLogo)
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

  it('highlights the section of a legacy parent page', () => {
    renderNavigation('/main.php?p=601');

    expect(
      screen.getByRole('button', { name: 'Configuration' })
    ).toHaveAttribute('data-selected', 'true');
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
    renderNavigation('/monitoring/resources', menuDataWithAbout);

    await userEvent.click(
      screen.getByRole('button', { name: labelCentreonLogo })
    );

    expect(await screen.findByTestId('location')).toHaveTextContent(
      routeMap.about
    );
  });

  it('shows the logo as an image when the About page is not allowed', () => {
    renderNavigation();

    expect(screen.getByRole('img', { name: labelCentreonLogo })).toBeVisible();
    expect(
      screen.queryByRole('button', { name: labelCentreonLogo })
    ).not.toBeInTheDocument();
  });

  it('renders and toggles the menu when the browser blocks the storage', async () => {
    const blockStorage = (): never => {
      throw new DOMException('The storage is blocked', 'SecurityError');
    };
    const getItem = rs
      .spyOn(Storage.prototype, 'getItem')
      .mockImplementation(blockStorage);
    const setItem = rs
      .spyOn(Storage.prototype, 'setItem')
      .mockImplementation(blockStorage);

    try {
      renderNavigation();

      await userEvent.click(
        screen.getByRole('button', { name: labelExpandMenu })
      );

      expect(
        await screen.findByRole('button', { name: labelCollapseMenu })
      ).toBeVisible();
    } finally {
      getItem.mockRestore();
      setItem.mockRestore();
    }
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

  it('exposes the topology page number of every entry', async () => {
    renderNavigation();

    expect(
      screen.getByRole('button', { name: 'Configuration' })
    ).toHaveAttribute('data-navigation-id', '6');

    await userEvent.click(screen.getByRole('button', { name: 'Monitoring' }));

    expect(
      await screen.findByRole('link', { name: 'Resources Status' })
    ).toHaveAttribute('data-navigation-id', '200');
  });

  describe('PLG slot', () => {
    const getSlot = (): HTMLElement =>
      document.querySelector('[data-plg-slot="navigation"]') as HTMLElement;

    it('takes no space until content is injected into it', () => {
      renderNavigation();

      expect(getComputedStyle(getSlot()).display).toBe('none');

      getSlot().append(document.createElement('button'));

      expect(getComputedStyle(getSlot()).display).not.toBe('none');
    });

    it('keeps the injected content when the mode and the page change', async () => {
      renderNavigation();

      const injected = document.createElement('button');
      injected.textContent = 'Injected';
      getSlot().append(injected);

      await userEvent.click(
        screen.getByRole('button', { name: labelExpandMenu })
      );
      await userEvent.click(
        await screen.findByRole('button', { name: 'Configuration' })
      );
      await userEvent.click(
        await screen.findByRole('button', { name: 'Hosts' })
      );
      await userEvent.click(
        (await screen.findAllByRole('link', { name: 'Hosts' }))[0]
      );

      expect(await screen.findByTestId('location')).toHaveTextContent(
        '/main.php?p=60101'
      );

      await userEvent.click(
        screen.getByRole('button', { name: labelCollapseMenu })
      );

      expect(getSlot()).toContainElement(injected);
      expect(injected).toBeVisible();
    });
  });
});
