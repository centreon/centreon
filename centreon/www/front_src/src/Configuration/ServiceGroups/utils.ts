import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'alias',
  'actions',
  'is_activated'
];

export const filtersInitialValues: Filters = {
  alias: '',
  disabled: false,
  enabled: false,
  name: '',
  search: ''
};

export const filtersAtomKey = 'filters_service_groups';
export const columnsAtomKey = 'columns_service_groups';
