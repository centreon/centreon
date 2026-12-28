import {
  Column,
  Group,
  InputProps,
  type MemoizedListing,
  Method
} from '@centreon/ui';

import type { PrimitiveAtom } from 'jotai';
import type { ComponentProps, ComponentType } from 'react';
import type { JsonDecoder } from 'ts.data.json';
import { ObjectSchema } from 'yup';

export type ResourceRow = Record<string, unknown> & { id?: number | string };

export type NamedEntity = {
  id: number;
  name: string;
};

export enum ResourceType {
  Host = 'host',
  Service = 'service',
  HostGroup = 'host group',
  ServiceGroup = 'service group',
  AdditionalConfiguration = 'additional configuration',
  Command = 'command',
  HostTemplate = 'host template',
  ServiceTemplate = 'service template',
  AgentConfiguration = 'agent configuration'
}

export interface Form {
  inputs: Array<InputProps>;
  groups: Array<Group>;
  validationSchema: ObjectSchema<object>;
  defaultValues: object;
  // Opt-in: what the panel shows when it edits a selection at once. The
  // adapter receives the form values and returns the body sent to each row.
  massChange?: MassChangeForm;
}

export interface MassChangeForm {
  adapter: (values: Record<string, unknown>) => object;
  defaultValues: object;
  // A consequence the confirmation must spell out, given what was typed.
  getConfirmationWarning?: (values: Record<string, unknown>) => string | null;
  groups: Array<Group>;
  inputs: Array<InputProps>;
  validationSchema: ObjectSchema<object>;
}

export type Filters = {
  name: string;
  enabeld?: boolean;
  disabled?: boolean;
} & Record<string, string | boolean>;

// An inline action a module adds to the row. Unlike the shared duplicate and
// delete icons, its visibility is entirely the module's call.
export interface RowAction {
  Icon: ComponentType<{ className?: string }>;
  dataTestId: (row: ResourceRow) => string;
  isVisible?: (row: ResourceRow) => boolean;
  label: string;
  onClick: (row: ResourceRow) => void;
}

export interface MassiveAction {
  Icon: ComponentType;
  dataTestId: string;
  label: string;
  onClick: (rows: Array<ResourceRow>) => void;
}

export interface Actions {
  delete?: (row?: ResourceRow) => boolean;
  duplicate?: (row?: ResourceRow) => boolean;
  enableDisable?: (row?: ResourceRow) => boolean;
  massive?:
    | boolean
    | {
        delete?: boolean;
        duplicate?: boolean;
        enable?: boolean;
        disable?: boolean;
      };
  edit?: boolean;
  // Whether an opened resource can be changed; every one by default.
  editable?: (resource: ResourceRow) => boolean;
  // Whether a row click opens its form; every one by default.
  openable?: (row: ResourceRow) => boolean;
  // Whether a row can be checked, select-all included; every row by default.
  selectable?: (row: ResourceRow) => boolean;
  viewDetails?: boolean;
  rowActions?: Array<RowAction>;
  massiveActions?: Array<MassiveAction>;
  // Keep the per-row cells on screen without write access and let each decide
  // what it shows. Modules gating on write access alone leave this off.
  rowActionsWithoutWriteAccess?: boolean;
}

// Theme spacing units, or `full` to match the search field's width.
export type FiltersPanelWidth = number | 'full';

// How the listing nests the items of a row under it. The base row actions read
// a nested item as a resource: `delete` and `duplicate` have to refuse it.
export type SubItems = ComponentProps<typeof MemoizedListing>['subItems'];

export interface ToolbarActionsProps {
  rows: Array<ResourceRow>;
}

export interface ConfigurationBase<TFilters> {
  resourceType: ResourceType;
  columns: Array<Column>;
  form: Form;
  api: APIType;
  filtersConfiguration: Array<FilterConfiguration>;
  filtersInitialValues: TFilters;
  defaultSelectedColumnIds: Array<string>;
  actions?: Actions;
  labels: {
    title: string;
    description?: string;
    welcomePage: {
      title: string;
      description?: string;
      actions: {
        create: string;
      };
    };
  };
  columnsAtomKey: string;
  filtersAtomKey: string;
  selectedColumnIdsAtom: PrimitiveAtom<Array<string>>;
  filtersAtom: PrimitiveAtom<TFilters>;
  isWelcomePageDisplayedAtom: PrimitiveAtom<boolean>;
  navbar?: Array<{
    label: string;
    link: string;
  }>;
  filtersPanelWidth?: FiltersPanelWidth;
  // Where the create/edit form opens. Modal by default.
  formVariant?: 'modal' | 'panel';
  // Width the panel opens at; the user can resize it from there.
  formPanelWidth?: number;
  // The column the listing opens sorted on, when it is not `name`.
  defaultSortField?: string;
  // What tells two listing rows apart, when `id` alone does not.
  getRowId?: (row: ResourceRow) => number | string;
  subItems?: SubItems;
  // What a module adds next to the Add button.
  ToolbarActions?: ComponentType<ToolbarActionsProps>;
}

export enum FieldType {
  Text = 'text',
  Status = 'status',
  MultiAutocomplete = 'multiAutocomplete',
  MultiConnectedAutocomplete = 'multiConnectedAutocomplete',
  SingleConnectedAutocomplete = 'singleConnectedAutocomplete',
  Checkbox = 'Checkbox',
  Checkboxes = 'Checkboxes'
}

export interface Endpoints {
  getAll: string;
  getOne?: ({ id }: { id: number | string }) => string;
  deleteOne?: ({ id }: { id: number | string }) => string;
  delete?: string;
  duplicate?: string | (({ id }: { id: number | string }) => string);
  enable?: (() => string) | ((params: { id: number | string }) => string);
  disable?: (() => string) | ((params: { id: number | string }) => string);
  create?: string;
  update?: ({ id }: { id: number | string }) => string;
}

export interface APIType {
  endpoints: Endpoints | null;
  // Override the default `./api/latest` of `customFetch`: `baseEndpoint` for
  // the listing, `writeBaseEndpoint` for the mutations. Separate because a
  // module can have the two on different prefixes while an API migrates.
  baseEndpoint?: string;
  writeBaseEndpoint?: string;
  // The field a PATCH-based enable/disable sets, when an endpoint does not
  // spell it the way the older migrated listings do.
  activationField?: string;
  // The status column sorts on `activationField` unless the endpoint cannot
  // sort on it.
  isActivationSortable?: boolean;
  // The form field a save refused as a conflict (409) is reported on, such as
  // a name already taken, instead of in a snackbar.
  conflictField?: string;
  decoders?: {
    getOne?: JsonDecoder.Decoder<unknown>;
    getAll?: JsonDecoder.Decoder<unknown>;
  };
  adapter?: (data: unknown) => unknown;
  apiFormat?: 'Standard' | 'JSON-LD';
  methods?: {
    update?: Method;
    // The mass change's own write, when the edit replaces the record: a
    // selection only sends what changed. Falls back to `update`.
    massUpdate?: Method;
    enable?: Method;
    disable?: Method;
  };
  isSingleDuplicate?: boolean;
  // The query parameter the search bar fills, for an endpoint that searches
  // several fields at once. Without it, the bar edits the `name` filter.
  // JSON-LD only (`apiFormat: 'JSON-LD'`): with the Standard format the
  // search bar would have no effect.
  searchQueryParameter?: string;
  // Row duplicate asks the copy's name and POSTs `{ name }`; needs a per-id `duplicate` endpoint.
  isDuplicateWithName?: boolean;
}

export interface FilterConfiguration {
  name: string;
  fieldName?: string;
  fieldType: FieldType;
  options?: Array<{ id: number | string; name: string }>;
  getEndpoint?: (parameters: Record<string, unknown>) => string;
  // Overrides the default `./api/latest` of `customFetch`. API Platform routes
  // are only aliased under that prefix when allowlisted, so most need `./api`.
  baseEndpoint?: string;
  // The autocomplete reads `{ result, meta }`; a Hydra selector needs a decoder
  // built with `apiFormat: 'JSON-LD'` to get there.
  decoder?: JsonDecoder.Decoder<unknown>;
  // A checkbox sends `fieldName=true` when checked. A filter whose parameter
  // reads the other way round names it here instead: it is then sent as `true`
  // when the box is unchecked, and left out when checked.
  uncheckedQueryParameter?: string;
}

export interface Configuration {
  resourceType: ResourceType | null;
  api: APIType | null;
  filtersConfiguration?: Array<FilterConfiguration>;
  filtersInitialValues: Filters;
  defaultSelectedColumnIds: Array<string>;
  actions?: Actions;
  filtersPanelWidth?: FiltersPanelWidth;
}
