import { toIds } from '../../../Configuration/ResourceForm/selector';
import type { FormValues, Payload } from '../models';

// The status is left out: the switches of the listing and of the panel write
// it on their own, and a new group is enabled.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  action_access_ids: toIds(values.actionAccesses),
  alias: values.alias.trim(),
  contact_group_ids: toIds(values.contactGroups),
  contact_ids: toIds(values.contacts),
  menu_access_ids: toIds(values.menuAccesses),
  name: values.name.trim(),
  resource_access_ids: toIds(values.resourceAccesses)
});
