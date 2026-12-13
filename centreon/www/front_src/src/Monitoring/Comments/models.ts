import type { SelectEntry } from '@centreon/ui';

export type ResourceType = 'host' | 'service';

// What wrote a comment: a user, or the engine when a downtime starts, a
// resource flaps or a problem is acknowledged.
export type CommentEntryType =
  | 'user'
  | 'downtime'
  | 'flapping'
  | 'acknowledgement';

export interface NamedResource {
  id: number;
  name: string;
}

// The API leaves an unset value out: such a field may be missing or null.
export interface Comment {
  author?: string | null;
  entryTime: string;
  entryType?: CommentEntryType | null;
  host: NamedResource;
  id: number;
  persistent: boolean;
  resourceType: ResourceType;
  // The name users know the service by, its technical description aside.
  service?: (NamedResource & { description: string }) | null;
  // As stored: always rendered as plain text, never as HTML.
  text?: string | null;
}

export interface Filters {
  author: string;
  hostName: string;
  persistentOnly: boolean;
  search: string;
  serviceName: string;
  text: string;
  types: Array<ResourceType>;
}

export interface CommentFormValues {
  hosts: Array<SelectEntry>;
  // As the form's checkbox holds it.
  persistent: { checked: boolean };
  services: Array<SelectEntry>;
  text: string;
}

export interface AddCommentsPayload {
  persistent: boolean;
  resources: Array<{ host_id: number; service_id?: number }>;
  text: string;
}

export type SortField = 'entry_time' | 'host_name' | 'service_name' | 'author';
export type SortOrder = 'asc' | 'desc';
