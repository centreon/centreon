import {
  type BuildListingEndpointParameters,
  buildListingEndpoint,
  type SearchParameter
} from '@centreon/ui';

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

// The form's selectors, each under the template routes so a user with the
// right to edit templates reads them without another right.
const getFormEndpoint = (name: string): string =>
  `${serviceTemplatesListEndpoint}/${name}`;

export const serviceTemplateFormCommandsEndpoint = getFormEndpoint('commands');
export const serviceTemplateFormTimePeriodsEndpoint =
  getFormEndpoint('timeperiods');
// Takes `exclude_template_id`: a template cannot inherit from itself or its
// descendants.
export const serviceTemplateFormServiceTemplatesEndpoint =
  getFormEndpoint('service_templates');
export const serviceTemplateFormHostTemplatesEndpoint =
  getFormEndpoint('host_templates');
export const serviceTemplateFormServiceCategoriesEndpoint =
  getFormEndpoint('service_categories');
export const serviceTemplateFormServiceSeveritiesEndpoint =
  getFormEndpoint('service_severities');
export const serviceTemplateFormGraphTemplatesEndpoint =
  getFormEndpoint('graph_templates');
export const serviceTemplateFormTrapsEndpoint = getFormEndpoint('traps');
export const serviceTemplateFormContactsEndpoint = getFormEndpoint('contacts');
export const serviceTemplateFormContactGroupsEndpoint =
  getFormEndpoint('contact_groups');
export const serviceTemplateFormMediasEndpoint = getFormEndpoint('medias');

// The macros a parent template hands down.
export const getServiceTemplateMacrosEndpoint = ({
  id
}: {
  id: number | string;
}): string => `${serviceTemplatesListEndpoint}/service_templates/${id}/macros`;

// The parent template selector. Selectors take `name[lk]`, not the `search`
// payload the autocomplete builds. Given the edited template, the route
// leaves it and its descendants out: a template cannot inherit from them.
export const getParentTemplateEndpoint =
  (editedTemplateId: number | null) =>
  ({ search, page }: { search?: SearchParameter; page?: number }): string => {
    // Once a value is selected the autocomplete prepends a `$ni` condition
    // excluding it, so the typed text is not necessarily the first one.
    const searchedValue = search?.conditions
      ?.map((condition) => condition?.values?.$lk)
      .find((value): value is string => typeof value === 'string');

    return buildListingEndpoint({
      apiFormat: 'JSON-LD',
      baseEndpoint: serviceTemplateFormServiceTemplatesEndpoint,
      customQueryParameters: [
        ...(searchedValue
          ? [
              {
                name: 'name[lk]',
                // The autocomplete wraps the typed text in `%`.
                value: searchedValue.slice(1, -1)
              }
            ]
          : []),
        ...(editedTemplateId
          ? [{ name: 'exclude_template_id', value: String(editedTemplateId) }]
          : [])
      ],
      parameters: {
        limit: 10,
        page,
        sort: { name: 'ASC' }
      } as BuildListingEndpointParameters['parameters']
    });
  };
