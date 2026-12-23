import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'description',
  'whole_types',
  'access_rules',
  'actions'
];

export const filtersInitialValues: Filters = {
  disabled: false,
  enabled: false,
  search: ''
};

export const filtersAtomKey = 'filters_resource_accesses';
export const columnsAtomKey = 'columns_resource_accesses';
