import { mergeDeepRight } from 'ramda';

import {
  serviceTemplateFormCommandsEndpoint,
  serviceTemplateFormContactGroupsEndpoint,
  serviceTemplateFormContactsEndpoint,
  serviceTemplateFormGraphTemplatesEndpoint,
  serviceTemplateFormHostTemplatesEndpoint,
  serviceTemplateFormMediasEndpoint,
  serviceTemplateFormServiceCategoriesEndpoint,
  serviceTemplateFormServiceSeveritiesEndpoint,
  serviceTemplateFormServiceTemplatesEndpoint,
  serviceTemplateFormTimePeriodsEndpoint,
  serviceTemplateFormTrapsEndpoint
} from '../api/endpoints';

// Inline PNG: `useLoadImage` only needs `onload` to fire.
export const serviceTemplateIcon =
  'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAFUlEQVR42mNg6O4mDY1qGNUwfDUAAED3FhAEZJ4nAAAAAElFTkSuQmCC';

const genid = (id: string): string => `/centreon/api/.well-known/genid/${id}`;

// Rows: 1 full; 2 without alias, icon, intervals or parent (`skip_null_values`);
// 3 locked, null icon, a normal interval only. `totalItems` exceeds the page;
// undeclared JSON-LD keys (`@id`/`@type`) must be ignored.
export const getListingResponse = () => ({
  '@context': '/centreon/api/contexts/ServiceTemplate',
  '@id': '/centreon/api/configuration/service_templates',
  '@type': 'Collection',
  member: [
    {
      '@id': '/centreon/api/configuration/service_templates/1',
      '@type': 'ServiceTemplate',
      alias: 'Generic service',
      icon: {
        '@id': genid('8f3c2a1b9e7d4c6a5b0f'),
        '@type': 'Icon',
        id: 5,
        name: 'centreon.png',
        url: serviceTemplateIcon
      },
      id: 1,
      is_locked: false,
      name: 'generic-service-custom',
      normal_check_interval: 5,
      retry_check_interval: 1,
      template: {
        '@id': genid('1d9e4b7c2a6f3e8b0c5a'),
        '@type': 'Template',
        id: 2,
        name: 'generic-service'
      }
    },
    {
      '@id': '/centreon/api/configuration/service_templates/2',
      '@type': 'ServiceTemplate',
      id: 2,
      is_locked: false,
      name: 'generic-service'
    },
    {
      '@id': '/centreon/api/configuration/service_templates/3',
      '@type': 'ServiceTemplate',
      alias: 'Cpu',
      icon: null,
      id: 3,
      is_locked: true,
      name: 'OS-Linux-SNMP-cpu-custom',
      normal_check_interval: 3,
      template: {
        '@id': genid('6b2e9f4a1c8d7e3b5a0c'),
        '@type': 'Template',
        id: 4,
        name: 'OS-Linux-SNMP-cpu'
      }
    }
  ],
  totalItems: 30
});

export const emptyListingResponse = {
  '@context': '/centreon/api/contexts/ServiceTemplate',
  '@id': '/centreon/api/configuration/service_templates',
  '@type': 'Collection',
  member: [],
  totalItems: 0
};

// The detail of each template the listing names: 1 full, 2 without alias
// (`skip_null_values`), 3 locked, 4 the parent of 3. One fragment per section
// of the form, merged deeply: each section fills in its own fragment only.
type Detail = Record<string, unknown>;

const listedTemplates: Record<number, { alias?: string; name: string }> = {
  1: { alias: 'Generic service', name: 'generic-service-custom' },
  2: { name: 'generic-service' },
  3: { alias: 'Cpu', name: 'OS-Linux-SNMP-cpu-custom' },
  4: { alias: 'Cpu', name: 'OS-Linux-SNMP-cpu' }
};

// General information.
const getGeneralInformationDetail = (id: number): Detail => ({
  ...listedTemplates[id],
  id,
  is_locked: id === 3
});

// Service monitoring properties.
const getMonitoringPropertiesDetail = (_id: number): Detail => ({});

// Relations.
const getRelationsDetail = (_id: number): Detail => ({});

// Monitoring engine / Scheduling options.
const getSchedulingDetail = (_id: number): Detail => ({});

// Notifications: template 1 carries them all but `recovery_delay` (left out,
// as `skip_null_values` does), 2 and 4 none, 3 only an interval. Never
// `use_only_contacts_from_host`: a template has no host.
export const getNotificationsResponse = (): Detail => ({
  contact_additive_inheritance: true,
  contact_group_additive_inheritance: false,
  contact_groups: [{ id: 3, name: 'Supervisors' }],
  contacts: [{ id: 1, name: 'admin' }],
  enabled: 'false',
  first_delay: 1,
  interval: 3,
  options: ['warning', 'critical', 'recovery'],
  timeperiod: { id: 20, name: '24x7' }
});

const notificationsDetails: Record<number, Detail> = {
  1: getNotificationsResponse(),
  3: { interval: 5 }
};

const getNotificationsDetail = (id: number): Detail =>
  notificationsDetails[id] ? { notifications: notificationsDetails[id] } : {};

// What a form that never touched the notifications sends.
export const untouchedNotificationsPayload = {
  contact_groups: [],
  contacts: [],
  enabled: 'use_default',
  first_delay: null,
  interval: null,
  options: [],
  recovery_delay: null,
  timeperiod_id: null
};

// Advanced.
const getAdvancedDetail = (_id: number): Detail => ({});

export const getServiceTemplateResponse = (id: number): Detail =>
  [
    getGeneralInformationDetail,
    getMonitoringPropertiesDetail,
    getRelationsDetail,
    getSchedulingDetail,
    getNotificationsDetail,
    getAdvancedDetail
  ].reduce<Detail>(
    (detail, getFragment) => mergeDeepRight(detail, getFragment(id)),
    {
      '@context': '/centreon/api/contexts/ServiceTemplate',
      '@id': `/centreon/api/configuration/service_templates/${id}`,
      '@type': 'ServiceTemplate'
    }
  );

const getSelectorResponse = (
  member: Array<Record<string, unknown>> = []
): Detail => ({
  ...emptyListingResponse,
  member,
  totalItems: member.length
});

// What each selector of the form answers, by endpoint. Each section fills in
// its own lines.
export const getFormSelectorResponses = (): Record<string, Detail> => ({
  [serviceTemplateFormCommandsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormTimePeriodsEndpoint]: getSelectorResponse([
    { id: 20, name: '24x7' },
    { id: 21, name: 'workhours' }
  ]),
  [serviceTemplateFormServiceTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormHostTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormServiceCategoriesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormServiceSeveritiesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormGraphTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormTrapsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormContactsEndpoint]: getSelectorResponse([
    { id: 1, name: 'admin' },
    { id: 2, name: 'guest' }
  ]),
  [serviceTemplateFormContactGroupsEndpoint]: getSelectorResponse([
    { id: 3, name: 'Supervisors' },
    { id: 4, name: 'Guests' }
  ]),
  [serviceTemplateFormMediasEndpoint]: getSelectorResponse()
});
