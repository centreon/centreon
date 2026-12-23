import type { NamedEntity } from '../../Configuration/models';

// How many of each entity a group is linked to.
export interface AccessGroupCounts {
  actionAccessesCount: number;
  contactGroupsCount: number;
  contactsCount: number;
  identityProviderRulesCount: number;
  menuAccessesCount: number;
  resourceAccessesCount: number;
}

export interface AccessGroupListItem extends NamedEntity, AccessGroupCounts {
  alias: string;
  isActivated: boolean;
}

export interface LinkedContact extends NamedEntity {
  // Told to those who can edit the group only.
  isAdministrator?: boolean;
}

export interface FormValues {
  actionAccesses: Array<NamedEntity>;
  alias: string;
  contactGroups: Array<NamedEntity>;
  contacts: Array<LinkedContact>;
  menuAccesses: Array<NamedEntity>;
  name: string;
  resourceAccesses: Array<NamedEntity>;
}

// Read by the panel's header and the delete confirmation, never sent.
export interface AccessGroupDetail
  extends FormValues,
    Omit<AccessGroupListItem, 'alias' | 'name'> {}

export interface Payload {
  action_access_ids: Array<number>;
  alias: string;
  contact_group_ids: Array<number>;
  contact_ids: Array<number>;
  menu_access_ids: Array<number>;
  name: string;
  resource_access_ids: Array<number>;
}

export interface Filters {
  disabled: boolean;
  enabled: boolean;
  search: string;
}
