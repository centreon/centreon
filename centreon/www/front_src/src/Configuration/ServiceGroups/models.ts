export interface ServiceGroupListItem {
  // Optional in the database: a group made through CLAPI may have none.
  alias?: string | null;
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
