import type { ResourceOptions } from '../../../ResourceForm/models';
import { serviceTemplatesBaseEndpoint } from '../../api/endpoints';

export const serviceTemplateResource: ResourceOptions = {
  baseEndpoint: serviceTemplatesBaseEndpoint,
  idPrefix: 'service-template-form'
};
