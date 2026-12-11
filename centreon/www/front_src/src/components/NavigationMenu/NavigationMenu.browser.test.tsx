import { SvgIcon, type SvgIconProps } from '@mui/material';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
  forwardRef,
  type MouseEvent,
  type ReactElement,
  useEffect,
  useState
} from 'react';

import {
  labelCollapseMenu,
  labelExpandMenu,
  labelMainNavigation
} from '../../Navigation/translatedLabels';
import type { RouteHierarchy } from './models';
import NavigationMenu, { type NavigationMenuProps } from './NavigationMenu';

const Icon = (props: SvgIconProps): ReactElement => (
  <SvgIcon {...props}>
    <circle cx="12" cy="12" r="8" />
  </SvgIcon>
);

const routes: Array<RouteHierarchy> = [
  { Icon, label: 'Home', route: '/home' },
  {
    Icon,
    label: 'Configuration',
    route: '/hosts',
    subRoutes: [
      {
        groups: [
          {
            label: 'Inventory',
            subRoutes: [{ label: 'Hosts list', route: '/hosts' }]
          }
        ],
        label: 'Hosts',
        route: '/hosts'
      },
      {
        groups: [
          {
            label: 'Management',
            subRoutes: [
              { label: 'Business Views', route: '/ba/views' },
              {
                label: 'Indicators',
                nonDisplayedRoutes: ['/ba/indicators/new'],
                route: '/ba/indicators'
              }
            ]
          },
          {
            label: 'Help',
            subRoutes: [
              {
                badge: 'Beta',
                label: 'Troubleshooter',
                route: '/ba/troubleshooter'
              }
            ]
          }
        ],
        label: 'Business Activity',
        route: '/ba/views'
      }
    ]
  },
  {
    Icon,
    label: 'Administration',
    route: '/users',
    subRoutes: [{ label: 'Users', route: '/users' }]
  }
];

const labels = {
  collapse: labelCollapseMenu,
  expand: labelExpandMenu,
  navigation: labelMainNavigation
};

interface RenderedMenu {
  onNavigate: ReturnType<typeof rs.fn>;
  onPopoverOpenChange: ReturnType<typeof rs.fn>;
  onToggle: ReturnType<typeof rs.fn>;
  rerender: (props: Partial<NavigationMenuProps>) => void;
}

const renderMenu = (props: Partial<NavigationMenuProps> = {}): RenderedMenu => {
  const onNavigate = rs.fn();
  const onPopoverOpenChange = rs.fn();
  const onToggle = rs.fn();

  const renderWith = (
    nextProps: Partial<NavigationMenuProps>
  ): ReactElement => (
    <NavigationMenu
      isOpen={false}
      labels={labels}
      onNavigate={onNavigate}
      onPopoverOpenChange={onPopoverOpenChange}
      onToggle={onToggle}
      routes={routes}
      {...nextProps}
    />
  );

  // Keeps the menu mounted across prop changes: `rerender` would replace the
  // theme wrapper added by `render`.
  const setNextPropsRef: {
    current: (nextProps: Partial<NavigationMenuProps>) => void;
  } = { current: () => undefined };

  const Harness = (): ReactElement => {
    const [nextProps, setProps] = useState<Partial<NavigationMenuProps>>({});

    useEffect(() => {
      setNextPropsRef.current = setProps;
    }, []);

    return renderWith({ ...props, ...nextProps });
  };

  render(<Harness />);

  return {
    onNavigate,
    onPopoverOpenChange,
    onToggle,
    rerender: (nextProps): void => act(() => setNextPropsRef.current(nextProps))
  };
};

const findPopover = (): Promise<HTMLElement> =>
  screen.findByRole('region', { name: 'Configuration' });

const openConfigurationPopover = async (): Promise<HTMLElement> => {
  await userEvent.click(screen.getByRole('button', { name: 'Configuration' }));

  return findPopover();
};

const expectPopoverClosed = async (
  onPopoverOpenChange: ReturnType<typeof rs.fn>
): Promise<void> => {
  await waitFor(() => {
    expect(
      screen.queryByRole('region', { name: 'Configuration' })
    ).not.toBeInTheDocument();
  });
  expect(onPopoverOpenChange).toHaveBeenLastCalledWith(false);
};

describe('NavigationMenu', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('collapsed', () => {
    it('opens the popover of a parent entry with its groups when it is clicked', async () => {
      const { onPopoverOpenChange } = renderMenu();

      await userEvent.click(
        screen.getByRole('button', { name: 'Configuration' })
      );

      const popover = await findPopover();

      expect(
        within(popover).getByRole('button', { name: 'Hosts' })
      ).toBeVisible();
      await userEvent.click(
        within(popover).getByRole('button', { name: 'Business Activity' })
      );
      expect(
        await within(popover).findByRole('list', { name: 'Management' })
      ).toBeVisible();
      expect(within(popover).getByRole('list', { name: 'Help' })).toBeVisible();
      expect(within(popover).getByText('Beta')).toBeVisible();
      expect(onPopoverOpenChange).toHaveBeenLastCalledWith(true);
    });

    it('navigates and closes the popover when a leaf is clicked', async () => {
      const { onNavigate, onPopoverOpenChange } = renderMenu();

      await userEvent.click(
        screen.getByRole('button', { name: 'Configuration' })
      );
      await userEvent.click(
        within(await findPopover()).getByRole('button', {
          name: 'Business Activity'
        })
      );
      await userEvent.click(
        await screen.findByRole('button', { name: 'Indicators' })
      );

      expect(onNavigate).toHaveBeenCalledWith('/ba/indicators');
      expect(onPopoverOpenChange).toHaveBeenLastCalledWith(false);
      await waitFor(() => {
        expect(
          screen.queryByRole('region', { name: 'Configuration' })
        ).not.toBeInTheDocument();
      });
    });

    it('navigates directly when a top-level leaf is clicked', async () => {
      const { onNavigate } = renderMenu();

      await userEvent.click(screen.getByRole('button', { name: 'Home' }));

      expect(onNavigate).toHaveBeenCalledWith('/home');
      expect(
        screen.queryByRole('region', { name: 'Home' })
      ).not.toBeInTheDocument();
    });

    it('navigates to the route of a parent entry when it is double-clicked', async () => {
      const { onNavigate } = renderMenu();

      await userEvent.dblClick(
        screen.getByRole('button', { name: 'Configuration' })
      );

      expect(onNavigate).toHaveBeenCalledWith('/hosts');
    });

    it('hides the rail scrollbar and gives the popover a translucent one', async () => {
      renderMenu();

      expect(getComputedStyle(screen.getByRole('list')).scrollbarWidth).toBe(
        'none'
      );

      const popover = await openConfigurationPopover();

      expect(getComputedStyle(popover).scrollbarColor).toContain(
        'rgba(255, 255, 255, 0.22)'
      );
    });

    it('closes the popover and focuses its entry again when the Escape key is pressed', async () => {
      const { onPopoverOpenChange } = renderMenu();

      await openConfigurationPopover();
      await userEvent.keyboard('{Escape}');

      await expectPopoverClosed(onPopoverOpenChange);
      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveFocus();
    });

    it('moves the focus into the popover when it opens', async () => {
      renderMenu();

      const configuration = screen.getByRole('button', {
        name: 'Configuration'
      });

      configuration.focus();
      await userEvent.keyboard('{Enter}');

      const popover = await findPopover();

      expect(configuration).toHaveAttribute('aria-controls', popover.id);
      await waitFor(() => {
        expect(
          within(popover).getByRole('button', { name: 'Hosts' })
        ).toHaveFocus();
      });
    });

    it('closes the popover when the focus leaves the menu', async () => {
      const { onPopoverOpenChange } = renderMenu();
      const outside = document.createElement('button');
      document.body.append(outside);

      await openConfigurationPopover();
      act(() => outside.focus());

      await expectPopoverClosed(onPopoverOpenChange);
      outside.remove();
    });

    it('keeps the popover open when the focus moves within it', async () => {
      renderMenu();

      const popover = await openConfigurationPopover();
      act(() =>
        within(popover)
          .getByRole('button', { name: 'Business Activity' })
          .focus()
      );

      expect(
        screen.getByRole('region', { name: 'Configuration' })
      ).toBeInTheDocument();
    });

    it('closes the popover when its entry is clicked again', async () => {
      const { onPopoverOpenChange } = renderMenu();

      await openConfigurationPopover();
      await userEvent.click(
        screen.getByRole('button', { name: 'Configuration' })
      );

      await expectPopoverClosed(onPopoverOpenChange);
    });

    it('switches to the popover of another entry when it is clicked', async () => {
      renderMenu();

      await openConfigurationPopover();
      await userEvent.click(
        screen.getByRole('button', { name: 'Administration' })
      );

      expect(
        await screen.findByRole('region', { name: 'Administration' })
      ).toBeVisible();
      expect(
        screen.queryByRole('region', { name: 'Configuration' })
      ).not.toBeInTheDocument();
    });

    it('closes the popover on a click outside the menu', async () => {
      const { onPopoverOpenChange } = renderMenu();

      await openConfigurationPopover();
      await userEvent.click(document.body);

      await expectPopoverClosed(onPopoverOpenChange);
    });

    it.each(['header', 'footer'])(
      'closes the popover on a click in the menu %s',
      async (slot) => {
        const { onPopoverOpenChange } = renderMenu({
          footer: <button type="button">footer</button>,
          header: <button type="button">header</button>
        });

        await openConfigurationPopover();
        await userEvent.click(screen.getByRole('button', { name: slot }));

        await expectPopoverClosed(onPopoverOpenChange);
      }
    );

    it('keeps the popover open on a click inside it', async () => {
      renderMenu();

      const popover = await openConfigurationPopover();
      await userEvent.click(within(popover).getByText('Configuration'));

      expect(
        screen.getByRole('region', { name: 'Configuration' })
      ).toBeVisible();
    });

    it.each(['blur', 'resize'])(
      'closes the popover when the window fires %s',
      async (eventName) => {
        const { onPopoverOpenChange } = renderMenu();

        await openConfigurationPopover();
        window.dispatchEvent(new Event(eventName));

        await expectPopoverClosed(onPopoverOpenChange);
      }
    );

    it('closes the popover when the menu is expanded', async () => {
      const { onPopoverOpenChange, rerender } = renderMenu();

      await openConfigurationPopover();
      rerender({ isOpen: true });

      await expectPopoverClosed(onPopoverOpenChange);
    });

    it('keeps the popover open on the refetched routes, with their pages', async () => {
      const { rerender } = renderMenu();

      await openConfigurationPopover();
      rerender({
        routes: routes.map((entry) =>
          entry.label === 'Configuration'
            ? { ...entry, subRoutes: entry.subRoutes?.slice(0, 1) }
            : { ...entry }
        )
      });

      const popover = await findPopover();

      await waitFor(() => {
        expect(
          within(popover).queryByRole('button', { name: 'Business Activity' })
        ).not.toBeInTheDocument();
      });
      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveAttribute('aria-expanded', 'true');
    });

    it('closes the popover when its entry is gone from the refetched routes', async () => {
      const { onPopoverOpenChange, rerender } = renderMenu();

      await openConfigurationPopover();
      rerender({
        routes: routes.filter(({ label }) => label !== 'Configuration')
      });

      await expectPopoverClosed(onPopoverOpenChange);
    });

    it('closes the popover when the rail scrolls', async () => {
      const { onPopoverOpenChange } = renderMenu();

      await openConfigurationPopover();
      within(screen.getByRole('navigation'))
        .getAllByRole('list')[0]
        .dispatchEvent(new Event('scroll'));

      await expectPopoverClosed(onPopoverOpenChange);
    });

    it('highlights the path to a non-displayed route and expands its accordion', async () => {
      renderMenu({ selectedRoute: '/ba/indicators/new' });

      const configuration = screen.getByRole('button', {
        name: 'Configuration'
      });

      expect(configuration).toHaveAttribute('data-selected', 'true');
      expect(screen.getByRole('button', { name: 'Home' })).toHaveAttribute(
        'data-selected',
        'false'
      );

      await userEvent.click(configuration);

      const popover = await findPopover();

      expect(
        within(popover).getByRole('button', { name: 'Business Activity' })
      ).toHaveAttribute('aria-expanded', 'true');
      expect(
        within(popover).getByRole('button', { name: 'Hosts' })
      ).toHaveAttribute('aria-expanded', 'false');
      expect(
        within(popover).getByRole('button', { name: 'Indicators' })
      ).toHaveAttribute('aria-current', 'page');
    });

    it('highlights the icon of the entry holding the current sub-page, also on hover', async () => {
      renderMenu({ selectedRoute: '/ba/indicators/new' });

      const transparent = 'rgba(0, 0, 0, 0)';
      const getIconBackground = (name: string): string =>
        getComputedStyle(
          screen.getByRole('button', { name }).firstElementChild as Element
        ).backgroundColor;

      const selectedBackground = getIconBackground('Configuration');

      expect(selectedBackground).not.toBe(transparent);
      expect(getIconBackground('Home')).toBe(transparent);
      expect(getIconBackground('Administration')).toBe(transparent);

      await userEvent.hover(
        screen.getByRole('button', { name: 'Configuration' })
      );

      await waitFor(() =>
        expect(getIconBackground('Configuration')).toBe(selectedBackground)
      );
    });

    it('renders the leaves with the given link component', async () => {
      const clickedLinks: Array<string> = [];
      const Link = forwardRef<
        HTMLAnchorElement,
        { onClick?: (event: MouseEvent<HTMLAnchorElement>) => void; to: string }
      >(({ to, onClick, ...props }, ref) => (
        <a
          {...props}
          href={to}
          onClick={(event): void => {
            event.preventDefault();
            clickedLinks.push(to);
            onClick?.(event);
          }}
          ref={ref}
        />
      ));
      const { onNavigate } = renderMenu({ LinkComponent: Link });

      await userEvent.click(
        within(await openConfigurationPopover()).getByRole('button', {
          name: 'Hosts'
        })
      );

      const link = await screen.findByText('Hosts list');

      expect(link.closest('a')).toHaveAttribute('href', '/hosts');

      await userEvent.click(link);

      expect(clickedLinks).toEqual(['/hosts']);
      expect(onNavigate).not.toHaveBeenCalled();
    });

    it('renders a top-level leaf with the given link component', () => {
      const Link = forwardRef<HTMLAnchorElement, { to: string }>(
        ({ to, ...props }, ref) => <a {...props} href={to} ref={ref} />
      );

      renderMenu({ LinkComponent: Link });

      expect(screen.getByRole('link', { name: 'Home' })).toHaveAttribute(
        'href',
        '/home'
      );
    });
  });

  describe('expanded', () => {
    it('navigates to the route of a root entry when it is double-clicked', async () => {
      const { onNavigate } = renderMenu({ isOpen: true });

      await userEvent.dblClick(
        screen.getByRole('button', { name: 'Configuration' })
      );

      expect(onNavigate).toHaveBeenCalledWith('/hosts');
    });

    it('displays the entries inline and toggles the menu', async () => {
      const { onToggle } = renderMenu({
        isOpen: true,
        selectedRoute: '/ba/views'
      });

      expect(
        screen.queryByRole('region', { name: 'Configuration' })
      ).not.toBeInTheDocument();
      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveAttribute('aria-expanded', 'true');
      expect(
        screen.getByRole('button', { name: 'Business Views' })
      ).toHaveAttribute('aria-current', 'page');

      await userEvent.click(
        screen.getByRole('button', { name: labelCollapseMenu })
      );

      expect(onToggle).toHaveBeenCalledTimes(1);
    });

    it('highlights the selected page only, on its whole row', () => {
      renderMenu({ isOpen: true, selectedRoute: '/ba/views' });

      const transparent = 'rgba(0, 0, 0, 0)';
      const configuration = screen.getByRole('button', {
        name: 'Configuration'
      });

      expect(getComputedStyle(configuration).fontWeight).toBe('500');
      expect(getComputedStyle(configuration).backgroundColor).toBe(transparent);
      expect(
        getComputedStyle(
          screen.getByRole('button', { name: 'Business Activity' })
        ).backgroundColor
      ).toBe(transparent);
      expect(
        getComputedStyle(screen.getByRole('button', { name: 'Business Views' }))
          .backgroundColor
      ).not.toBe(transparent);
    });

    it('labels the groups only when an entry has several of them', async () => {
      renderMenu({ isOpen: true, selectedRoute: '/ba/views' });

      expect(screen.getByText('Management')).toBeVisible();
      expect(screen.getByText('Help')).toBeVisible();

      await userEvent.click(screen.getByRole('button', { name: 'Hosts' }));

      expect(await screen.findByText('Hosts list')).toBeVisible();
      expect(screen.queryByText('Inventory')).not.toBeInTheDocument();
    });

    it('draws a line along every submenu', () => {
      renderMenu({ isOpen: true, selectedRoute: '/ba/views' });

      const submenuOf = (name: string): HTMLElement =>
        screen
          .getByRole('button', { name })
          .closest('.MuiAccordion-root')
          ?.querySelector('.MuiAccordionDetails-root') as HTMLElement;

      expect(getComputedStyle(submenuOf('Configuration')).borderLeftWidth).toBe(
        '1px'
      );
      expect(
        getComputedStyle(submenuOf('Business Activity')).borderLeftWidth
      ).toBe('1px');
    });

    it('expands one entry at a time on each level', async () => {
      renderMenu({ isOpen: true, selectedRoute: '/ba/views' });

      const businessActivity = screen.getByRole('button', {
        name: 'Business Activity'
      });

      expect(businessActivity).toHaveAttribute('aria-expanded', 'true');

      await userEvent.click(screen.getByRole('button', { name: 'Hosts' }));

      await waitFor(() => {
        expect(screen.getByRole('button', { name: 'Hosts' })).toHaveAttribute(
          'aria-expanded',
          'true'
        );
      });
      expect(businessActivity).toHaveAttribute('aria-expanded', 'false');

      await userEvent.click(
        screen.getByRole('button', { name: 'Administration' })
      );

      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: 'Administration' })
        ).toHaveAttribute('aria-expanded', 'true');
      });
      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveAttribute('aria-expanded', 'false');
    });

    it('navigates when a page is clicked without a link component', async () => {
      const { onNavigate } = renderMenu({
        isOpen: true,
        selectedRoute: '/ba/views'
      });

      await userEvent.click(screen.getByRole('button', { name: 'Indicators' }));

      expect(onNavigate).toHaveBeenCalledWith('/ba/indicators');
    });

    it('expands the entry holding the new route when the route changes', async () => {
      const { rerender } = renderMenu({
        isOpen: true,
        selectedRoute: '/ba/views'
      });

      rerender({ selectedRoute: '/users' });

      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: 'Administration' })
        ).toHaveAttribute('aria-expanded', 'true');
      });
      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveAttribute('aria-expanded', 'false');
    });

    it('keeps the expanded entries when the route leaves the menu', () => {
      const { rerender } = renderMenu({
        isOpen: true,
        selectedRoute: '/ba/views'
      });

      rerender({ selectedRoute: undefined });

      expect(
        screen.getByRole('button', { name: 'Configuration' })
      ).toHaveAttribute('aria-expanded', 'true');
    });

    it('keeps an entry collapsed by the user until the route moves elsewhere', async () => {
      const { rerender } = renderMenu({
        isOpen: true,
        selectedRoute: '/ba/views'
      });

      await userEvent.click(
        screen.getByRole('button', { name: 'Configuration' })
      );
      rerender({ selectedRoute: '/ba/indicators' });

      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: 'Configuration' })
        ).toHaveAttribute('aria-expanded', 'false');
      });
    });
  });
});
