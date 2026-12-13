export interface ServiceGroupListItem {
  alias: string;
  id: number;
  isActivated: boolean;
  name: string;
}

// The fields the form subtask builds on; the relations come with it.
export interface ServiceGroupDetail extends ServiceGroupListItem {
  comment?: string | null;
  geoCoords?: string | null;
}

export interface Filters {
  alias: string;
  disabled: boolean;
  enabled: boolean;
  name: string;
  search: string;
}
