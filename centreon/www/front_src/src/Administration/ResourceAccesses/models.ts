import type { NamedEntity } from '../../Configuration/models';

export interface ResourceAccessListItem extends NamedEntity {
  accessGroupsCount: number;
  description: string;
  // The types of resources it includes as a whole.
  includesAll: Array<string>;
  isActivated: boolean;
}

export interface FormValues {
  accessGroups: Array<NamedEntity>;
  allHosts: boolean;
  allHostGroups: boolean;
  allServiceGroups: boolean;
  allImageFolders: boolean;
  comment: string;
  description: string;
  name: string;
  hosts: Array<NamedEntity>;
  hostGroups: Array<NamedEntity>;
  excludedHosts: Array<NamedEntity>;
  serviceGroups: Array<NamedEntity>;
  metaServices: Array<NamedEntity>;
  imageFolders: Array<NamedEntity>;
  pollers: Array<NamedEntity>;
  hostCategories: Array<NamedEntity>;
  serviceCategories: Array<NamedEntity>;
}

// Read by the panel's header and the delete confirmation, never sent.
export interface ResourceAccessDetail extends FormValues {
  accessGroupsCount: number;
  id: number;
  isActivated: boolean;
}

export interface Payload {
  access_group_ids: Array<number>;
  all_hosts: boolean;
  all_host_groups: boolean;
  all_service_groups: boolean;
  all_image_folders: boolean;
  comment: string;
  description: string;
  name: string;
  host_ids: Array<number>;
  host_group_ids: Array<number>;
  excluded_host_ids: Array<number>;
  service_group_ids: Array<number>;
  meta_service_ids: Array<number>;
  image_folder_ids: Array<number>;
  poller_ids: Array<number>;
  host_category_ids: Array<number>;
  service_category_ids: Array<number>;
}

export interface Filters {
  disabled: boolean;
  enabled: boolean;
  search: string;
}
