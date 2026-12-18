// Served by API Platform, which is not aliased under the default `./api/latest`.
export const serviceTemplatesBaseEndpoint = './api';

export const serviceTemplatesListEndpoint = '/configuration/service_templates';

export const getServiceTemplateEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${serviceTemplatesListEndpoint}/${id}`;

export const getDuplicateServiceTemplateEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${serviceTemplatesListEndpoint}/${id}/_duplicate`;
