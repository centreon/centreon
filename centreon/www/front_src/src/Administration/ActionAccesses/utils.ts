import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'description',
  'access_rules',
  'actions'
];

export const filtersInitialValues: Filters = {
  disabled: false,
  enabled: false,
  search: ''
};

export const filtersAtomKey = 'filters_action_accesses';
export const columnsAtomKey = 'columns_action_accesses';
