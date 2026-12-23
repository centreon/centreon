import type { NamedEntity } from '../../Configuration/models';

// The same order as on the form.
export enum ActionCategory {
  Global = 'global',
  Poller = 'poller',
  Command = 'command',
  Service = 'service',
  Host = 'host',
  Engine = 'engine',
  Administration = 'administration'
}

export interface AccessAction {
  category: ActionCategory;
  id: string;
}

export interface ActionAccessListItem extends NamedEntity {
  accessGroupsCount: number;
  description: string;
  isActivated: boolean;
}

export interface FormValues {
  accessGroups: Array<NamedEntity>;
  description: string;
  name: string;
  // By name, those the platform cannot do included.
  actions: Array<string>;
}

// Read by the panel's header and the delete confirmation, never sent.
export interface ActionAccessDetail extends FormValues {
  accessGroupsCount: number;
  id: number;
  isActivated: boolean;
}

export interface Payload {
  access_group_ids: Array<number>;
  description: string;
  name: string;
  actions: Array<string>;
}

export interface Filters {
  disabled: boolean;
  enabled: boolean;
  search: string;
}
