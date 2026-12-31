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

// Service monitoring properties. 1 has a parent, its own command, arguments
// and macros: its own, a stored password (no value sent back) and one
// inherited from its parent. 2 is partial: no parent, no command, the keys
// left out (`skip_null_values`). 3 inherits everything from its parent 4,
// whose command is a Centreon Monitoring Agent one.
const getMonitoringPropertiesDetail = (id: number): Detail => {
  if (id === 1) {
    return {
      check_options: {
        args: ['80', '90'],
        command: {
          id: 9,
          is_centreon_monitoring_agent: false,
          name: 'check-centreon-cpu'
        },
        macros: [
          { id: 1, is_password: false, name: 'WARNING', value: '80' },
          { id: 2, is_password: true, name: 'API_TOKEN' },
          {
            id: 11,
            is_password: false,
            name: 'TIMEOUT',
            parent: 'template',
            value: '10'
          }
        ]
      },
      template: { id: 2, name: 'generic-service' }
    };
  }

  if (id === 4) {
    return {
      check_options: {
        command: {
          id: 8,
          is_centreon_monitoring_agent: true,
          name: 'check-centreon-ping'
        }
      }
    };
  }

  return id === 3 ? { template: { id: 4, name: 'OS-Linux-SNMP-cpu' } } : {};
};

// Relations. Template 1 has every relation; 2 an empty list for each, no
// severity nor graph template; 3 and 4 leave every key out
// (`skip_null_values`), and open on none.
const getRelationsDetail = (id: number): Detail => {
  if (id === 1) {
    return {
      categories: [{ id: 3, name: 'Web' }],
      graph_template: { id: 7, name: 'CPU' },
      host_templates: [
        { id: 11, name: 'OS-Linux-SNMP' },
        { id: 12, name: 'OS-Windows-SNMP' }
      ],
      severity: { id: 1, level: 2, name: 'Major' },
      traps: [{ id: 21, name: 'linkDown', vendor: { id: 3, name: 'Generic' } }]
    };
  }

  return id === 2
    ? {
        categories: [],
        graph_template: null,
        host_templates: [],
        severity: null,
        traps: []
      }
    : {};
};

// Monitoring engine / Scheduling options: 1 every field set, a retry interval
// left out; 3 (locked) a few; 2 and 4 none (`skip_null_values`). Never
// geographic coordinates.
const schedulingDetails: Record<number, Detail> = {
  1: {
    monitoring_engine: {
      action_url: 'https://example.com/actions/generic',
      active_check_enabled: 'false',
      alt_icon: 'Generic',
      check_period: { id: 21, name: 'workhours' },
      icon: { id: 12, name: 'cpu.png', url: serviceTemplateIcon },
      is_volatile: 'true',
      max_check_attempts: 3,
      normal_check_interval: 5,
      note: 'Generic service',
      passive_check_enabled: 'use_default'
    }
  },
  3: {
    monitoring_engine: {
      check_period: { id: 20, name: '24x7' },
      normal_check_interval: 3,
      note: 'CPU load'
    }
  }
};

const getSchedulingDetail = (id: number): Detail => schedulingDetails[id] ?? {};

// Notifications: template 1 carries them all but `recovery_delay` (left out,
// as `skip_null_values` does), 2 and 4 none, 3 only an interval. Never
// `use_only_contacts_from_host`: a template has no host.
const getNotificationsResponse = (): Detail => ({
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
  { id: 10, name: 'notify-by-email' }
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
  // One list for the check command and the event handler selectors.
  [serviceTemplateFormCommandsEndpoint]: getSelectorResponse([
    { id: 8, name: 'check-centreon-ping' },
    { id: 9, name: 'check-centreon-cpu' },
    ...advancedCommands
  ]),
  [serviceTemplateFormTimePeriodsEndpoint]: getSelectorResponse([
    { id: 20, name: '24x7' },
    { id: 21, name: 'workhours' }
  ]),
  [serviceTemplateFormServiceTemplatesEndpoint]: getSelectorResponse([
    { id: 2, name: 'generic-service' },
    { id: 4, name: 'OS-Linux-SNMP-cpu' }
  ]),
  [serviceTemplateFormHostTemplatesEndpoint]: getSelectorResponse([
    { id: 11, name: 'OS-Linux-SNMP' },
    { id: 12, name: 'OS-Windows-SNMP' },
    { id: 13, name: 'App-DB-MySQL' }
  ]),
  [serviceTemplateFormServiceCategoriesEndpoint]: getSelectorResponse([
    { id: 3, name: 'Web' },
    { id: 4, name: 'Database' }
  ]),
  [serviceTemplateFormServiceSeveritiesEndpoint]: getSelectorResponse([
    { id: 1, level: 2, name: 'Major' },
    { id: 2, level: 1, name: 'Critical' }
  ]),
  [serviceTemplateFormGraphTemplatesEndpoint]: getSelectorResponse([
    { id: 7, name: 'CPU' },
    { id: 8, name: 'Memory' }
  ]),
  // The vendor apart, as the services trap selector sends it.
  [serviceTemplateFormTrapsEndpoint]: getSelectorResponse([
    { id: 21, name: 'linkDown', vendor: { id: 3, name: 'Generic' } },
    { id: 22, name: 'linkUp', vendor: { id: 3, name: 'Generic' } }
  ]),
  [serviceTemplateFormContactsEndpoint]: getSelectorResponse([
    { id: 1, name: 'admin' },
    { id: 2, name: 'guest' }
  ]),
  [serviceTemplateFormContactGroupsEndpoint]: getSelectorResponse([
    { id: 3, name: 'Supervisors' },
    { id: 4, name: 'Guests' }
  ]),
  [serviceTemplateFormMediasEndpoint]: getSelectorResponse([
    { id: 12, name: 'cpu.png', url: serviceTemplateIcon },
    { id: 13, name: 'disk.png', url: serviceTemplateIcon }
  ])
});

// What parent template 2 lends: its own macros, one it inherits and one of its
// command. `skip_null_values` drops a null `parent`, `value` or `id`.
export const getParentTemplateMacrosResponse = () => ({
  '@type': 'ServiceTemplateMacrosOutput',
  id: 2,
  macros: [
    { id: 31, is_password: false, name: 'TIMEOUT', value: '10' },
    { id: 32, is_password: true, name: 'SNMP_COMMUNITY' },
    {
      id: 33,
      is_password: false,
      name: 'RETRIES',
      parent: 'template',
      value: '3'
    },
    { is_password: false, name: 'PORT', parent: 'command', value: '' }
  ],
  name: 'generic-service'
});
