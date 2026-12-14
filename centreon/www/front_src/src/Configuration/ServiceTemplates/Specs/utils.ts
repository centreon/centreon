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

// Notifications.
const getNotificationsDetail = (_id: number): Detail => ({});

// Advanced: 1 sets every field (`skip_null_values` drops the low flap
// threshold), 2 none, 3 (locked) a few, 4 none.
const advancedDetails: Record<number, Detail> = {
  1: {
    advanced: {
      acknowledgment_timeout: 15,
      check_freshness: 'true',
      comment: 'Checked by the web team',
      event_handler: { id: 7, name: 'restart-httpd' },
      event_handler_args: ['80', 'graceful'],
      event_handler_enabled: 'false',
      flap_detection_enabled: 'true',
      freshness_threshold: 120,
      high_flap_threshold: 50,
      obsess_over_service: 'false',
      retain_non_status_information: 'use_default',
      retain_status_information: 'true',
      stalking_options: ['warning', 'critical']
    }
  },
  3: {
    advanced: {
      comment: 'Shipped with the plugin pack',
      event_handler: { id: 7, name: 'restart-httpd' },
      event_handler_enabled: 'true',
      stalking_options: ['ok']
    }
  }
};

const getAdvancedDetail = (id: number): Detail => advancedDetails[id] ?? {};

// The commands the event handler selector offers.
export const advancedCommands = [
  { id: 7, name: 'restart-httpd' },
  { id: 8, name: 'notify-by-email' }
];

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
  [serviceTemplateFormCommandsEndpoint]: getSelectorResponse(advancedCommands),
  [serviceTemplateFormTimePeriodsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormServiceTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormHostTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormServiceCategoriesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormServiceSeveritiesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormGraphTemplatesEndpoint]: getSelectorResponse(),
  [serviceTemplateFormTrapsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormContactsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormContactGroupsEndpoint]: getSelectorResponse(),
  [serviceTemplateFormMediasEndpoint]: getSelectorResponse()
});
