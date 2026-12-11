import type { ReactElement } from 'react';

import type { RouteHierarchy, SubRouteActions } from './models';
import SubRouteContent from './SubRouteContent';
import type { EntryVariant } from './styles';
import { useExpandedEntry } from './useExpandedEntry';
import { getChildRoutes, getEntryKey } from './utils';

interface Props {
  actions: SubRouteActions;
  /** Variant of the listed entries. */
  childVariant: EntryVariant;
  entry: RouteHierarchy;
}

/**
 * The children of an entry: its sub-routes, then its groups. When there are
 * several groups, each labelled group is under an uppercase header. One child
 * at most is expanded.
 */
const SubRouteList = ({
  actions,
  childVariant,
  entry
}: Props): ReactElement => {
  const { expandedKey, toggle } = useExpandedEntry(
    getChildRoutes(entry),
    actions.selectedRoute
  );
  // A single group has nothing to be told apart from.
  const showsGroupLabels = (entry.groups?.length ?? 0) > 1;

  const renderEntry = (subRoute: RouteHierarchy): ReactElement => {
    const key = getEntryKey(subRoute);

    return (
      <SubRouteContent
        actions={actions}
        entry={subRoute}
        isExpanded={expandedKey === key}
        key={key}
        onToggle={(): void => toggle(key)}
        variant={childVariant}
      />
    );
  };

  return (
    <div className="flex flex-col gap-0.5">
      {entry.subRoutes?.map(renderEntry)}
      {entry.groups?.map((group) => (
        // Group labels are translated topology names, not unique: its pages are.
        <div key={group.subRoutes.map(getEntryKey).join('|')}>
          {showsGroupLabels && group.label && (
            <p className="m-0 px-2 pt-2 pb-1 text-xs font-bold uppercase text-white/60">
              {group.label}
            </p>
          )}
          <ul
            aria-label={showsGroupLabels ? group.label : undefined}
            className="m-0 flex list-none flex-col gap-0.5 p-0"
          >
            {group.subRoutes.map((subRoute) => (
              <li key={getEntryKey(subRoute)}>{renderEntry(subRoute)}</li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  );
};

export default SubRouteList;
