import type { NamedEntity } from '../models';

export interface ServiceGroupListItem {
  // Optional in the database: a group made through CLAPI may have none.
  alias?: string | null;
  id: number;
  isActivated: boolean;
  name: string;
}

// A service template as the group links it: on one of its host templates.
// The pair has no id of its own, so the form makes one of its two ids, which
// the autocomplete needs to tell the chips apart.
export interface ServiceTemplatePair {
  hostTemplateId: number;
  id: string;
  name: string;
  serviceTemplateId: number;
}

// What the form edits; the detail endpoint is decoded straight into it.
export interface ServiceGroupFormValues {
  alias: string;
  comment: string;
  geoCoords: string;
  isActivated: boolean;
  name: string;
  // Cloud only.
  resourceAccessRules: Array<NamedEntity>;
  // Named `<host> / <service>`.
  services: Array<NamedEntity>;
  serviceTemplates: Array<ServiceTemplatePair>;
}

export interface ServiceGroupDetail extends ServiceGroupFormValues {
  id: number;
}

export interface ServiceGroupPayload {
  activated: boolean;
  alias: string;
  comment: string | null;
  geo_coords: string | null;
  name: string;
  resource_access_rule_ids?: Array<number>;
  service_ids: Array<number>;
  service_templates: Array<{
    host_template_id: number;
    service_template_id: number;
  }>;
}

export interface Filters {
  alias: string;
  disabled: boolean;
  enabled: boolean;
  name: string;
  search: string;
}
