import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'base',
  'minimum_value',
  'usage',
  'is_default',
  'actions'
];

export const filtersInitialValues: Filters = {
  name: ''
};

export const filtersAtomKey = 'centreon-graph-templates-filters-1';
export const columnsAtomKey = 'centreon-graph-templates-columns-1';
