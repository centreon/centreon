import {
  getNotificationDelaysBlock,
  getNotificationRecipientsBlock,
  getNotifyOnBlock,
  type NotificationOptions
} from '../../../ResourceForm/fieldBlocks/notifications';
import {
  labelCritical,
  labelNone,
  labelUnknown,
  labelWarning
} from '../../../ResourceForm/translatedLabels';
import {
  serviceTemplateFormContactGroupsEndpoint,
  serviceTemplateFormContactsEndpoint,
  serviceTemplateFormTimePeriodsEndpoint
} from '../../api/endpoints';
import {
  labelDowntimeScheduled,
  labelFlapping,
  labelRecovery
} from '../../translatedLabels';
import { serviceTemplateResource as resource } from './resource';

// Legacy `w,u,c,r,f,s,n`, as the service templates API is assumed to spell
// them (the services API's values).
const serviceTemplateNotificationOptions: NotificationOptions = [
  [labelWarning, 'warning'],
  [labelUnknown, 'unknown'],
  [labelCritical, 'critical'],
  [labelRecovery, 'recovery'],
  [labelFlapping, 'flapping'],
  [labelDowntimeScheduled, 'downtime_scheduled'],
  [labelNone, 'none']
];

// Notifications: the service ones, without "inherit only contacts from host"
// (a template has no host), neither shown nor sent. None exists on cloud.
export const notificationsBlocks = [
  getNotificationRecipientsBlock({
    contactGroupsEndpoint: serviceTemplateFormContactGroupsEndpoint,
    contactsEndpoint: serviceTemplateFormContactsEndpoint,
    resource,
    // A key the detail leaves out (`skip_null_values`) keeps its default.
    withOptionalDetailKeys: true
  }),
  getNotifyOnBlock({
    options: serviceTemplateNotificationOptions,
    resource,
    withOptionalDetailKeys: true
  }),
  getNotificationDelaysBlock({
    resource,
    timePeriodsEndpoint: serviceTemplateFormTimePeriodsEndpoint
  })
] as const;
