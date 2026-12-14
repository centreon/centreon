import { getGraphTemplateBlock } from '../../../ResourceForm/fieldBlocks/graphTemplate';
import { getRelationListBlock } from '../../../ResourceForm/fieldBlocks/relationList';
import { getSeverityBlock } from '../../../ResourceForm/fieldBlocks/severity';
import { getSnmpTrapsBlock } from '../../../ResourceForm/fieldBlocks/snmpTraps';
import {
  serviceTemplateFormGraphTemplatesEndpoint,
  serviceTemplateFormHostTemplatesEndpoint,
  serviceTemplateFormServiceCategoriesEndpoint,
  serviceTemplateFormServiceSeveritiesEndpoint,
  serviceTemplateFormTrapsEndpoint
} from '../../api/endpoints';
import {
  labelGraphTemplate,
  labelLinkedHostTemplates,
  labelServiceCategories,
  labelServiceSeverity,
  labelServiceTraps
} from '../../translatedLabels';
import { serviceTemplateResource as resource } from './resource';

// Relations: the host templates the template is linked to and its SNMP
// traps, then what classifies it. No service group: a template has none.
export const relationsBlocks = [
  // The host templates that deploy a service from this template. Optional,
  // on-premise and cloud alike. A detail without them opens on none.
  getRelationListBlock({
    decoderNames: ['Host template', 'Host templates'],
    detailKey: 'host_templates',
    endpoint: serviceTemplateFormHostTemplatesEndpoint,
    id: 'linkedHostTemplates',
    label: labelLinkedHostTemplates,
    name: 'host-templates',
    payloadKey: 'host_template_ids',
    resource,
    withOptionalDetailKey: true
  }),
  // On-premise only.
  getSnmpTrapsBlock({
    endpoint: serviceTemplateFormTrapsEndpoint,
    label: labelServiceTraps,
    resource
  }),
  // As on a service: the user's visible categories only, none when the
  // detail leaves them out.
  getRelationListBlock({
    decoderNames: ['Category', 'Categories'],
    endpoint: serviceTemplateFormServiceCategoriesEndpoint,
    id: 'categories',
    label: labelServiceCategories,
    name: 'categories',
    payloadKey: 'category_ids',
    resource,
    withOptionalDetailKey: true
  }),
  // `name (level)`, as the legacy form shows a severity.
  getSeverityBlock({
    endpoint: serviceTemplateFormServiceSeveritiesEndpoint,
    label: labelServiceSeverity,
    resource,
    withLevel: true
  }),
  // On-premise only.
  getGraphTemplateBlock({
    endpoint: serviceTemplateFormGraphTemplatesEndpoint,
    label: labelGraphTemplate,
    resource
  })
] as const;
