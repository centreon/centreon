import { ListItemButton } from '@mui/material';

import { Tooltip } from '@centreon/ui/components';

import type { ReactElement } from 'react';

import type { RouteHierarchy, SubRouteActions } from './models';
import SubRouteContent from './SubRouteContent';
import { focusClassName } from './styles';
import { containsRoute, hasChildRoutes } from './utils';

interface Props {
  actions: SubRouteActions;
  entry: RouteHierarchy;
  isExpanded: boolean;
  isMenuOpen: boolean;
  isPopoverOpen: boolean;
  onNavigate: (route: string) => void;
  onToggleExpanded: () => void;
  onTogglePopover: (entry: RouteHierarchy, element: HTMLElement) => void;
  popoverId: string;
}

/**
 * A top-level entry. Expanded menu: an inline accordion. Collapsed menu: an
 * icon that opens the entry popover, or links to the entry when it is a leaf.
 * Double-clicking a parent navigates to its route.
 */
const NavigationMenuItem = ({
  actions,
  entry,
  isExpanded,
  isMenuOpen,
  isPopoverOpen,
  onNavigate,
  onToggleExpanded,
  onTogglePopover,
  popoverId
}: Props): ReactElement => {
  if (isMenuOpen) {
    return (
      <li>
        <SubRouteContent
          actions={actions}
          entry={entry}
          isExpanded={isExpanded}
          onDoubleClick={(): void => onNavigate(entry.route)}
          onToggle={onToggleExpanded}
          variant="root"
        />
      </li>
    );
  }

  const { Icon, label, route } = entry;
  const { LinkComponent, onSelect } = actions;
  const hasChildren = hasChildRoutes(entry);
  const linkProps =
    !hasChildren && LinkComponent
      ? { component: LinkComponent, to: route }
      : {};
  // The icon of the entry holding the current page, or one of its sub-pages,
  // stays highlighted, like a selected row.
  const isSelected = containsRoute(entry, actions.selectedRoute);
  const iconBackgroundClassName = isSelected
    ? 'bg-white/40'
    : `group-hover:bg-white/16 dark:group-hover:bg-white/8 ${isPopoverOpen ? 'bg-white/16 dark:bg-white/8' : ''}`;

  return (
    <li>
      <Tooltip
        followCursor={false}
        label={isPopoverOpen ? '' : label}
        position="right"
      >
        <ListItemButton
          {...linkProps}
          aria-controls={isPopoverOpen ? popoverId : undefined}
          aria-expanded={hasChildren ? isPopoverOpen : undefined}
          aria-label={label}
          className={`group size-11 flex-none justify-center rounded-sm p-0 hover:bg-transparent ${focusClassName}`}
          data-navigation-id={entry.id}
          data-selected={isSelected}
          onClick={(event): void =>
            hasChildren
              ? onTogglePopover(entry, event.currentTarget)
              : onSelect(route)
          }
          onDoubleClick={
            hasChildren ? (): void => onNavigate(route) : undefined
          }
        >
          <span
            className={`flex size-7 items-center justify-center rounded-sm text-white transition-colors duration-120 ${iconBackgroundClassName}`}
          >
            {Icon ? (
              <Icon />
            ) : (
              <span className="text-sm font-bold">{label.charAt(0)}</span>
            )}
          </span>
        </ListItemButton>
      </Tooltip>
    </li>
  );
};

export default NavigationMenuItem;
