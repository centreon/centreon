import type { Filters } from './models';

export const filtersStorageKey = 'centreon-monitoring-comments-filters';
export const selectedColumnsStorageKey = 'centreon-monitoring-comments-columns';

export const defaultFilters: Filters = {
  author: '',
  hostName: '',
  persistentOnly: false,
  search: '',
  serviceName: '',
  text: '',
  types: []
};

export const defaultSelectedColumnIds = [
  'host',
  'service',
  'text',
  'author',
  'entry_time',
  'persistent',
  'actions'
];
