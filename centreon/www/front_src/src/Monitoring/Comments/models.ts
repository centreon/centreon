import type { SelectEntry } from '@centreon/ui';

import type { MonitoredResource, ResourceType } from '../shared/models';

// What wrote a comment: a user, or the engine when a downtime starts, a
// resource flaps or a problem is acknowledged.
export type CommentEntryType =
  | 'user'
  | 'downtime'
  | 'flapping'
  | 'acknowledgement';

// The API leaves an unset value out: such a field may be missing or null.
export interface Comment extends MonitoredResource {
  author?: string | null;
  entryTime: string;
  entryType?: CommentEntryType | null;
  id: number;
  persistent: boolean;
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
