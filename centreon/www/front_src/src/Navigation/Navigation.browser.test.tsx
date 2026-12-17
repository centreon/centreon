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

  // The About page is open to every user: no menu entry grants it.
  it('opens the About page when the logo is clicked', async () => {
    renderNavigation();

    await userEvent.click(
      screen.getByRole('button', { name: labelCentreonLogo })
    );

    expect(await screen.findByTestId('location')).toHaveTextContent(
      routeMap.about
    );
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

  describe('PLG slots', () => {
    const getSlot = (name = 'navigation-1'): HTMLElement =>
      document.querySelector(`[data-plg-slot="${name}"]`) as HTMLElement;

    // The markup a guide is expected to inject (see PlgSlots): a
    // `.plg-nav-item` button, icon then label.
    const injectEntry = (slot: HTMLElement, label: string): HTMLElement => {
      const entry = document.createElement('button');
      entry.className = 'plg-nav-item';
      entry.setAttribute('aria-label', label);
      entry.innerHTML = `<svg viewBox="0 0 28 28"></svg><span>${label}</span>`;
      slot.append(entry);

      return entry;
    };

    it('marks the visible rail of the menu as the Pendo anchor that holds the slots', () => {
      renderNavigation();

      expect(document.querySelectorAll('[data-plg-menu]')).toHaveLength(1);

      const rail = document.querySelector('[data-plg-menu]') as HTMLElement;

      expect(rail).toBe(screen.getByTestId('sidebar'));
      expect(rail.contains(getSlot('resource-center'))).toBe(true);
      expect(
        parseFloat(getComputedStyle(rail).borderBottomLeftRadius)
      ).toBeGreaterThan(0);
    });

    it('takes no space until content is injected', () => {
      renderNavigation();

      const slots = screen.getByTestId('plg-slots');
      const entries = screen
        .getByRole('button', { name: 'Monitoring' })
        .closest('ul') as HTMLElement;

      expect(slots.getBoundingClientRect().height).toBe(0);
      // Its own margin cancels the gap of the menu.
      expect(slots.getBoundingClientRect().top).toBe(
        entries.getBoundingClientRect().bottom
      );

      injectEntry(getSlot(), 'Infra Monitoring');

      expect(slots.getBoundingClientRect().height).toBeGreaterThan(0);
    });

    it.each([
      'navigation-1',
      'navigation-2',
      'navigation-3',
      'resource-center'
    ])(
      'keeps the empty %s slot visible, for Pendo to target it',
      async (name) => {
        renderNavigation();

        const isVisible = (): boolean => {
          const { height, width } = getSlot(name).getBoundingClientRect();

          return (
            getComputedStyle(getSlot(name)).display !== 'none' &&
            height > 0 &&
            width > 0
          );
        };

        expect(isVisible()).toBe(true);

        await userEvent.click(
          screen.getByRole('button', { name: labelExpandMenu })
        );

        expect(isVisible()).toBe(true);
      }
    );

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

    it('tells the injected content whether the menu is open', async () => {
      renderNavigation();

      expect(getSlot()).toHaveAttribute('data-menu-state', 'closed');
      expect(getSlot('resource-center')).toHaveAttribute(
        'data-menu-state',
        'closed'
      );

      await userEvent.click(
        screen.getByRole('button', { name: labelExpandMenu })
      );

      expect(getSlot()).toHaveAttribute('data-menu-state', 'open');
      expect(getSlot('resource-center')).toHaveAttribute(
        'data-menu-state',
        'open'
      );
    });

    it('shows the label of an injected entry only in the expanded menu', async () => {
      renderNavigation();

      const entry = injectEntry(getSlot(), 'Log Management');
      const label = entry.querySelector('span') as HTMLElement;

      expect(entry.getBoundingClientRect().width).toBe(44);
      expect(label.getBoundingClientRect().width).toBeLessThanOrEqual(1);
      expect(
        screen.getByRole('button', { name: 'Log Management' })
      ).toBeVisible();

      await userEvent.click(
        screen.getByRole('button', { name: labelExpandMenu })
      );

      await waitFor(() => {
        expect(entry.getBoundingClientRect().width).toBeGreaterThan(44);
      });
      expect(label.getBoundingClientRect().width).toBeGreaterThan(1);
    });

    it('separates the resource center only when a product-led growth slot is filled too', () => {
      renderNavigation();

      const resourceCenter = getSlot('resource-center');
      injectEntry(getSlot('navigation-1'), 'Infra Monitoring');

      // An empty resource center slot gets no separator.
      expect(getComputedStyle(resourceCenter).borderTopWidth).toBe('0px');

      getSlot('navigation-1').replaceChildren();
      injectEntry(resourceCenter, 'Help');

      expect(getComputedStyle(resourceCenter).borderTopWidth).toBe('0px');

      injectEntry(getSlot('navigation-2'), 'Log Management');

      expect(getComputedStyle(resourceCenter).borderTopWidth).toBe('1px');
    });

    it('displays the product-led growth entries in the order of their slots', () => {
      renderNavigation();

      injectEntry(getSlot('navigation-3'), 'Experience Monitoring');
      injectEntry(getSlot('navigation-1'), 'Infra Monitoring');
      injectEntry(getSlot('navigation-2'), 'Log Management');
      injectEntry(getSlot('resource-center'), 'Help');

      const tops = [
        'Infra Monitoring',
        'Log Management',
        'Experience Monitoring',
        'Help'
      ].map(
        (name) =>
          screen.getByRole('button', { name }).getBoundingClientRect().top
      );

      // Strictly increasing: stacked, not side by side, with Help last.
      tops.slice(1).forEach((top, index) => {
        expect(top).toBeGreaterThan(tops[index]);
      });
    });
  });
});
