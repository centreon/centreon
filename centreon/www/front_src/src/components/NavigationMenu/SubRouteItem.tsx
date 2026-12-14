import { ListItemButton } from '@mui/material';

import type { ReactElement } from 'react';

import EntryLabel from './EntryLabel';
import type { RouteHierarchy, SubRouteActions } from './models';
import {
  type EntryVariant,
  getRowClassName,
  selectedRowClassName
} from './styles';
import { containsRoute } from './utils';

interface Props {
  actions: SubRouteActions;
  entry: RouteHierarchy;
  variant: EntryVariant;
}

/** A page. Only the selected one is highlighted, on its whole row. */
const SubRouteItem = ({ actions, entry, variant }: Props): ReactElement => {
  const { LinkComponent, onSelect, selectedRoute } = actions;
  const isSelected = containsRoute(entry, selectedRoute);
  const linkProps = LinkComponent
    ? { component: LinkComponent, to: entry.route }
    : {};

  return (
    <ListItemButton
      {...linkProps}
      aria-current={isSelected ? 'page' : undefined}
      className={`${getRowClassName(variant)} ${isSelected ? selectedRowClassName : ''}`}
      data-navigation-id={entry.id}
      data-selected={isSelected}
      onClick={(): void => onSelect(entry.route)}
    >
      <EntryLabel entry={entry} variant={variant} />
    </ListItemButton>
  );
};

export default SubRouteItem;
