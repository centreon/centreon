import { toIds } from '../../../Configuration/ResourceForm/selector';
import type { FormValues, Payload } from '../models';

// The status is left out: the switches of the listing and of the panel write
// it on their own, and a new resource access is enabled.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  access_group_ids: toIds(values.accessGroups),
  all_host_groups: values.allHostGroups,
  all_hosts: values.allHosts,
  all_image_folders: values.allImageFolders,
  all_service_groups: values.allServiceGroups,
  comment: values.comment.trim(),
  description: values.description.trim(),
  excluded_host_ids: toIds(values.excludedHosts),
  host_category_ids: toIds(values.hostCategories),
  host_group_ids: values.allHostGroups ? [] : toIds(values.hostGroups),
  host_ids: values.allHosts ? [] : toIds(values.hosts),
  image_folder_ids: values.allImageFolders ? [] : toIds(values.imageFolders),
  meta_service_ids: toIds(values.metaServices),
  name: values.name.trim(),
  poller_ids: toIds(values.pollers),
  service_category_ids: toIds(values.serviceCategories),
  service_group_ids: values.allServiceGroups ? [] : toIds(values.serviceGroups)
});
