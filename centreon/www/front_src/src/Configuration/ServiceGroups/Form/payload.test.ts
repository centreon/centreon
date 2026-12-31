import type { ServiceGroupFormValues } from '../models';
import { defaultValues } from './defaultValues';
import { getPayload } from './payload';

const values: ServiceGroupFormValues = {
  alias: ' Web services ',
  comment: 'Front web',
  geoCoords: ' 48.85,2.35 ',
  isActivated: false,
  name: '  web-sg ',
  resourceAccessRules: [{ id: 1, name: 'Web team' }],
  services: [
    { id: 340, name: 'srv-web-01 / HTTP' },
    { id: 341, name: 'srv-db-01 / MySQL' }
  ],
  serviceTemplates: [
    {
      hostTemplateId: 3,
      id: '3-10',
      name: 'generic-host / generic-active-service',
      serviceTemplateId: 10
    }
  ]
};

describe('getPayload', () => {
  it('sends every field, trimmed, and each relation as ids', () => {
    expect(getPayload(values, { isCloudPlatform: false })).toEqual({
      activated: false,
      alias: 'Web services',
      comment: 'Front web',
      geo_coords: '48.85,2.35',
      name: 'web-sg',
      service_ids: [340, 341],
      service_templates: [{ host_template_id: 3, service_template_id: 10 }]
    });
  });

  it('sends the resource access rules on Cloud only', () => {
    expect(
      getPayload(values, { isCloudPlatform: true }).resource_access_rule_ids
    ).toEqual([1]);
    expect(getPayload(values, { isCloudPlatform: false })).not.toHaveProperty(
      'resource_access_rule_ids'
    );
  });

  it('unsets an emptied comment or geographic coordinates', () => {
    const payload = getPayload(
      { ...values, comment: '   ', geoCoords: '' },
      { isCloudPlatform: false }
    );

    expect(payload.comment).toBeNull();
    expect(payload.geo_coords).toBeNull();
  });

  it('creates an enabled group with no relation from the default values', () => {
    expect(getPayload(defaultValues, { isCloudPlatform: true })).toEqual({
      activated: true,
      alias: '',
      comment: null,
      geo_coords: null,
      name: '',
      resource_access_rule_ids: [],
      service_ids: [],
      service_templates: []
    });
  });
});
