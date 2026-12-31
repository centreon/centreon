import { isEmpty } from 'ramda';

import type { ServiceGroupFormValues, ServiceGroupPayload } from '../models';

// An emptied text unsets the value rather than storing an empty one.
const toNullable = (value: string): string | null => {
  const trimmed = value.trim();

  return isEmpty(trimmed) ? null : trimmed;
};

/**
 * The body of both the create (POST) and the update (PATCH): every field, each
 * relation as the list that replaces the links the user can see. The API
 * keeps the links the user cannot see, and the host group services.
 */
export const getPayload = (
  values: ServiceGroupFormValues,
  { isCloudPlatform }: { isCloudPlatform: boolean }
): ServiceGroupPayload => ({
  activated: values.isActivated,
  alias: values.alias.trim(),
  comment: toNullable(values.comment),
  geo_coords: toNullable(values.geoCoords),
  // Spaces become underscores on the server, which the listing then shows.
  name: values.name.trim(),
  // Ignored on-premise, so not sent there.
  ...(isCloudPlatform && {
    resource_access_rule_ids: values.resourceAccessRules.map(({ id }) => id)
  }),
  service_ids: values.services.map(({ id }) => id),
  service_templates: values.serviceTemplates.map(
    ({ hostTemplateId, serviceTemplateId }) => ({
      host_template_id: hostTemplateId,
      service_template_id: serviceTemplateId
    })
  )
});
