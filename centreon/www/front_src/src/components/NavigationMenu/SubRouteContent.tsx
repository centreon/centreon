import { Accordion, AccordionDetails, AccordionSummary } from '@mui/material';

import type { ReactElement } from 'react';

import EntryLabel from './EntryLabel';
import type { RouteHierarchy, SubRouteActions } from './models';
import SubRouteItem from './SubRouteItem';
import SubRouteList from './SubRouteList';
import {
  childListClassNames,
  childVariants,
  type EntryVariant,
  getRowClassName
} from './styles';
import { hasChildRoutes } from './utils';

interface CaretProps {
  isOpen: boolean;
  variant: EntryVariant;
}

const Caret = ({ isOpen, variant }: CaretProps): ReactElement => (
  <svg
    aria-hidden="true"
    className={`shrink-0 transition-transform duration-120 ${variant === 'root' ? 'size-4' : 'size-3.5'} ${isOpen ? 'rotate-180' : ''}`}
    fill="none"
    stroke="currentColor"
    strokeLinecap="round"
    strokeLinejoin="round"
    strokeWidth="2"
    viewBox="0 0 24 24"
  >
    <polyline points="6 9 12 15 18 9" />
  </svg>
);

interface Props {
  actions: SubRouteActions;
  entry: RouteHierarchy;
  isExpanded: boolean;
  onToggle: () => void;
  variant: EntryVariant;
}

/**
 * A page, or an accordion listing the entry children. Its parent decides
 * whether it is expanded, so that one sibling at most is.
 */
const SubRouteContent = ({
  actions,
  entry,
  isExpanded,
  onToggle,
  variant
}: Props): ReactElement => {
  if (!hasChildRoutes(entry)) {
    return <SubRouteItem actions={actions} entry={entry} variant={variant} />;
  }

  return (
    <Accordion
      className="border-0 bg-transparent text-inherit shadow-none before:hidden"
      disableGutters
      expanded={isExpanded}
      onChange={onToggle}
      slotProps={{ transition: { unmountOnExit: true } }}
    >
      <AccordionSummary
        classes={{ content: 'm-0 flex items-center gap-[inherit]' }}
        className={getRowClassName(variant)}
        data-navigation-id={entry.id}
      >
        <EntryLabel entry={entry} variant={variant} />
        <Caret isOpen={isExpanded} variant={variant} />
      </AccordionSummary>
      <AccordionDetails className={`p-0 ${childListClassNames[variant]}`}>
        <SubRouteList
          actions={actions}
          childVariant={childVariants[variant]}
          entry={entry}
        />
      </AccordionDetails>
    </Accordion>
  );
};

export default SubRouteContent;
