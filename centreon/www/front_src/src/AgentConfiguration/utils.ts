import type { Filters } from './models';

export const filtersInitialValues: Filters = {
  name: '',
  'poller.id': [],
  type: []
};

// The keys of the former page, so users keep their filters and columns.
const baseKey = 'centreon-app-agent-configuration-25.10-';

export const filtersAtomKey = `${baseKey}_filters`;
export const columnsAtomKey = `${baseKey}_column-ids`;

export const defaultSelectedColumnIds = ['name', 'type', 'pollers', 'actions'];
