import type { ServiceGroupFormValues } from '../models';

// A new group is enabled, as on the legacy page.
export const defaultValues: ServiceGroupFormValues = {
  alias: '',
  comment: '',
  geoCoords: '',
  isActivated: true,
  name: '',
  resourceAccessRules: [],
  services: [],
  serviceTemplates: []
};
