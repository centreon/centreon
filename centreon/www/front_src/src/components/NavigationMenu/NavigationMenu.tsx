import { ClickAwayListener } from '@mui/material';

import { isNil } from 'ramda';
import {
  type ElementType,
  type FocusEvent,
  type MouseEvent,
  type ReactElement,
  type ReactNode,
  useCallback,
  useEffect,
  useId,
  useRef,
  useState
} from 'react';

import { navigationMenuWidth } from './constants';
import type {
  NavigationMenuLabels,
  RouteHierarchy,
  SubRouteActions
} from './models';
import NavigationMenuItem from './NavigationMenuItem';
import PanelIcon from './PanelIcon';
import SubRouteList from './SubRouteList';
import { focusClassName } from './styles';
import { useExpandedEntry } from './useExpandedEntry';
import { getEntryKey } from './utils';

// The popover opens 4px from the menu and stays 8px from the viewport edges.
const popoverOffset = 4;
const viewportMargin = 8;
const popoverMinHeight = 240;

// The global thumb colour is unreadable on the menu background. The global
// styles already make it thin: only its colour changes, through the standard
// property and the webkit pseudo-element for browsers without it.
const scrollbarClassName =
  '[scrollbar-gutter:stable] [scrollbar-color:rgb(255_255_255/0.22)_transparent] [&::-webkit-scrollbar-thumb]:bg-white/22';

// Even a thin scrollbar would push the icons of the collapsed rail off
// centre: it scrolls without a visible scrollbar.
const hiddenScrollbarClassName = '[scrollbar-width:none]';

export interface NavigationMenuProps {
  /**
   * Displayed under the entries in both modes, and never remounted by a mode
   * or route change: content injected into it by a third party stays.
   */
  footer?: ReactNode;
  /** Displayed above the menu, for instance a logo. */
  header?: ReactNode;
  isOpen: boolean;
  labels: NavigationMenuLabels;
  /**
   * Router link rendered by leaves (receives `to`). Without it, leaves call
   * `onNavigate` on click.
   */
  LinkComponent?: ElementType;
  onNavigate: (route: string) => void;
  onPopoverOpenChange?: (isPopoverOpen: boolean) => void;
  onToggle: () => void;
  routes: Array<RouteHierarchy>;
  /** The displayed route, as found in `routes`. Highlights its ancestors. */
  selectedRoute?: string;
}

interface Popover {
  /**
   * The key of its entry: the routes are rebuilt when the navigation is
   * fetched again, so the entry is looked up in the current ones.
   */
  entryKey: string;
  left: number;
  top: number;
  /** The rail button that opened it, focused again on Escape. */
  trigger: HTMLElement;
}

interface ToggleButtonProps {
  isOpen: boolean;
  labels: NavigationMenuLabels;
  onClick: () => void;
}

/**
 * Expanded menu: a "Close panel" row, underlined. Collapsed menu: a square
 * icon button.
 */
const ToggleButton = ({
  isOpen,
  labels,
  onClick
}: ToggleButtonProps): ReactElement =>
  isOpen ? (
    <button
      aria-label={labels.collapse}
      className={`flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-t-sm border-0 border-b border-white/18 bg-transparent p-2 text-white transition-colors duration-120 hover:bg-white/12 dark:hover:bg-white/8 ${focusClassName}`}
      data-testid="navigation-menu-collapse"
      onClick={onClick}
      type="button"
    >
      <PanelIcon className="-scale-x-100" />
      <span className="whitespace-nowrap text-sm leading-5 font-medium">
        {labels.collapse}
      </span>
    </button>
  ) : (
    <button
      aria-label={labels.expand}
      className={`group flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-sm border-0 bg-transparent p-0 text-white ${focusClassName}`}
      data-testid="navigation-menu-expand"
      onClick={onClick}
      type="button"
    >
      <span className="flex size-7 items-center justify-center rounded-sm transition-colors duration-120 group-hover:bg-white/16 dark:group-hover:bg-white/8">
        <PanelIcon />
      </span>
    </button>
  );

const NavigationMenu = ({
  footer,
  header,
  isOpen,
  labels,
  LinkComponent,
  onNavigate,
  onPopoverOpenChange,
  onToggle,
  routes,
  selectedRoute
}: NavigationMenuProps): ReactElement => {
  const [popover, setPopover] = useState<Popover | null>(null);
  const popoverId = useId();
  const popoverRef = useRef<HTMLElement>(null);
  const entriesRef = useRef<HTMLUListElement>(null);
  const { expandedKey, toggle: toggleExpanded } = useExpandedEntry(
    routes,
    selectedRoute
  );

  const changePopover = useCallback(
    (nextPopover: Popover | null): void => {
      setPopover(nextPopover);
      onPopoverOpenChange?.(!isNil(nextPopover));
    },
    [onPopoverOpenChange]
  );

  const closePopover = useCallback(
    (): void => changePopover(null),
    [changePopover]
  );

  const popoverEntry = isNil(popover)
    ? undefined
    : routes.find((entry) => getEntryKey(entry) === popover.entryKey);

  const togglePopover = (entry: RouteHierarchy, element: HTMLElement): void => {
    const entryKey = getEntryKey(entry);

    if (popover?.entryKey === entryKey) {
      closePopover();

      return;
    }

    const { right, top } = element.getBoundingClientRect();

    changePopover({
      entryKey,
      left: right + popoverOffset,
      top: Math.max(
        viewportMargin,
        Math.min(top, window.innerHeight - popoverMinHeight)
      ),
      trigger: element
    });
  };

  const navigate = (route: string): void => {
    onNavigate(route);
    closePopover();
  };

  const toggleMenu = (): void => {
    closePopover();
    onToggle();
  };

  const actions: SubRouteActions = {
    LinkComponent,
    onSelect: (route): void => {
      if (isNil(LinkComponent)) {
        onNavigate(route);
      }
      closePopover();
    },
    selectedRoute
  };

  useEffect(() => {
    if (isOpen) {
      closePopover();
    }
  }, [isOpen, closePopover]);

  // Its entry is gone from the refetched navigation.
  useEffect(() => {
    if (!isNil(popover) && isNil(popoverEntry)) {
      closePopover();
    }
  }, [popover, popoverEntry, closePopover]);

  // Keyboard users land on the popover entries, not on the next rail icons.
  useEffect(() => {
    popoverRef.current
      ?.querySelector<HTMLElement>('a, button, [role="button"]')
      ?.focus();
  }, [popover?.entryKey]);

  useEffect(() => {
    if (isNil(popover)) {
      return undefined;
    }

    const closeOnEscape = (event: KeyboardEvent): void => {
      if (event.key === 'Escape') {
        closePopover();
        popover.trigger.focus();
      }
    };

    // A click inside an iframe (legacy pages) never reaches the document:
    // the window loses the focus instead.
    window.addEventListener('blur', closePopover);
    window.addEventListener('resize', closePopover);
    window.addEventListener('keydown', closeOnEscape);
    // It is placed next to its icon once: it would stay behind if the
    // collapsed rail scrolled.
    const entries = entriesRef.current;
    entries?.addEventListener('scroll', closePopover);

    return (): void => {
      window.removeEventListener('blur', closePopover);
      window.removeEventListener('resize', closePopover);
      window.removeEventListener('keydown', closeOnEscape);
      entries?.removeEventListener('scroll', closePopover);
    };
  }, [popover, closePopover]);

  // The header and the footer are inside the listener, so their clicks are
  // not click-aways: only the entries and the popover keep it open.
  const closePopoverOutsideEntries = (event: MouseEvent): void => {
    const target = event.target as Node;

    if (
      !entriesRef.current?.contains(target) &&
      !popoverRef.current?.contains(target)
    ) {
      closePopover();
    }
  };

  // Tabbing out of the popover, or of the rail, must not leave it covering
  // the page. Without a next target (a click on a non-focusable part of the
  // popover), the click-away decides.
  const closePopoverOnFocusOut = (event: FocusEvent): void => {
    const nextTarget = event.relatedTarget;

    if (
      !isNil(popover) &&
      !isNil(nextTarget) &&
      !entriesRef.current?.contains(nextTarget) &&
      !popoverRef.current?.contains(nextTarget)
    ) {
      closePopover();
    }
  };

  return (
    <ClickAwayListener onClickAway={closePopover}>
      <nav
        aria-label={labels.navigation}
        className="flex h-full shrink-0 flex-col overflow-hidden bg-background-paper px-2 pb-2 transition-[width] duration-200"
        onBlur={closePopoverOnFocusOut}
        onClickCapture={closePopoverOutsideEntries}
        style={{
          width: isOpen ? navigationMenuWidth.open : navigationMenuWidth.closed
        }}
      >
        {header}
        {/* data-plg-menu: Pendo guides place themselves next to this rail. Keep it. */}
        <div
          className={`flex min-h-0 flex-1 flex-col gap-2 overflow-hidden rounded-md bg-background-navigation text-white ${isOpen ? 'pr-2 pb-3 pl-0.5' : 'items-center pb-3'}`}
          data-plg-menu
          data-testid="sidebar"
        >
          <ToggleButton isOpen={isOpen} labels={labels} onClick={toggleMenu} />
          <ul
            className={`m-0 flex flex-1 list-none flex-col gap-2 overflow-x-hidden overflow-y-auto p-0 ${isOpen ? scrollbarClassName : `items-center ${hiddenScrollbarClassName}`}`}
            ref={entriesRef}
          >
            {routes.map((entry) => {
              const key = getEntryKey(entry);

              return (
                <NavigationMenuItem
                  actions={actions}
                  entry={entry}
                  isExpanded={expandedKey === key}
                  isMenuOpen={isOpen}
                  isPopoverOpen={popover?.entryKey === key}
                  key={key}
                  onNavigate={navigate}
                  onToggleExpanded={(): void => toggleExpanded(key)}
                  onTogglePopover={togglePopover}
                  popoverId={popoverId}
                />
              );
            })}
          </ul>
          {footer}
        </div>
        {popover && popoverEntry && (
          <section
            aria-label={popoverEntry.label}
            // Above the app header (MUI drawer level), which it can overlap
            // on short windows.
            className={`fixed z-[1300] flex w-53 flex-col overflow-y-auto rounded-md bg-background-navigation p-2 text-white shadow-[0_8px_24px_rgba(0,0,0,0.35)] ${scrollbarClassName}`}
            data-testid="navigation-menu-popover"
            id={popoverId}
            // A popover of another entry starts with its submenus collapsed.
            key={popover.entryKey}
            ref={popoverRef}
            style={{
              left: popover.left,
              maxHeight: `calc(100vh - ${popover.top + viewportMargin}px)`,
              top: popover.top
            }}
          >
            <p className="m-0 p-2 text-sm leading-5 font-medium">
              {popoverEntry.label}
            </p>
            <SubRouteList
              actions={actions}
              childVariant="popoverChild"
              entry={popoverEntry}
            />
          </section>
        )}
      </nav>
    </ClickAwayListener>
  );
};

export default NavigationMenu;
