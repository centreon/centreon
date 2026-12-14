import type { ResourceOptions } from '../../../ResourceForm/models';
import { serviceTemplatesBaseEndpoint } from '../../api/endpoints';

export const serviceTemplateResource: ResourceOptions = {
  baseEndpoint: serviceTemplatesBaseEndpoint,
  idPrefix: 'service-template-form',
  // As the services PATCH: `x_to_remove` on the relation lists too (Jira
  // MON-219820; the legacy massive change only had Incremental and
  // Replacement).
  relationUpdateModes: ['incremental', 'replacement', 'removal']
};
