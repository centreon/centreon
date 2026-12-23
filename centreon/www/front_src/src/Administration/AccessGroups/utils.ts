import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'alias',
  'contacts',
  'contact_groups',
  'actions'
];

export const filtersInitialValues: Filters = {
  disabled: false,
  enabled: false,
  search: ''
};

export const filtersAtomKey = 'filters_access_groups';
export const columnsAtomKey = 'columns_access_groups';
