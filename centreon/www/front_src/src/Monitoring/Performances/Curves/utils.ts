import type { Filters } from './models';

export const curvesPagePath = '/monitoring/performances/curves';

export const defaultSelectedColumnIds = [
  'name',
  'metric_name',
  'scope',
  'legend',
  'style',
  'is_default',
  'actions'
];

export const filtersInitialValues: Filters = {
  metric_name: '',
  name: ''
};

export const filtersAtomKey = 'centreon-graph-curves-filters-1';
export const columnsAtomKey = 'centreon-graph-curves-columns-1';

export const isHexColor = (value: unknown): value is string =>
  typeof value === 'string' && /^#[\da-f]{6}$/i.test(value.trim());

// How opaque the engine fills the area: transparency is a percentage.
export const getAreaOpacity = (transparency: number): number =>
  Math.min(Math.max((100 - transparency) / 100, 0), 1);

// What stands for a colour picked at random: a few of the theme's own.
export const randomColorStops = [
  'var(--color-chip-info)',
  'var(--color-chip-success)',
  'var(--color-chip-warning)',
  'var(--color-chip-error)'
];
