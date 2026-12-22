import { equals } from 'ramda';
import { createSearchParams } from 'react-router';

import type { ResourceRow } from '../models';
import type { Filters } from './models';

export const defaultSelectedColumnIds = [
  'name',
  'alias',
  'scheduling',
  'template',
  'actions'
];

export const filtersInitialValues: Filters = {
  include_locked: false,
  name: ''
};

export const filtersAtomKey = 'filters_service_templates';
export const columnsAtomKey = 'columns_service_templates';

// Deep link opening a template's form on this page, not the legacy one.
export const getServiceTemplateSearch = (id: number): string =>
  createSearchParams({ id: String(id), mode: 'edit' }).toString();

// A locked template cannot be selected, duplicated, deleted or changed. Only
// a template known to be unlocked is: a deep link opens the panel on an id
// alone, so its header offers Delete and Duplicate once the detail answers.
export const isUnlocked = (row?: ResourceRow): boolean =>
  equals(row?.isLocked, false);
