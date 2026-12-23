import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'alias',
  'access_rules',
  'actions'
];

export const filtersInitialValues: Filters = {
  disabled: false,
  enabled: false,
  search: ''
};

export const filtersAtomKey = 'filters_menu_accesses';
export const columnsAtomKey = 'columns_menu_accesses';
