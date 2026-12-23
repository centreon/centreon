import type { SearchParameter } from '@centreon/ui';

import { getParentTemplateEndpoint } from './endpoints';

const getParameters = (
  editedTemplateId: number | null,
  search?: SearchParameter
): URLSearchParams =>
  new URLSearchParams(
    getParentTemplateEndpoint(editedTemplateId)({ page: 1, search }).split(
      '?'
    )[1]
  );

const selected = { field: 'name', values: { $ni: ['generic-service'] } };

describe('getParentTemplateEndpoint', () => {
  it('sends the typed text as name[lk]', () => {
    const parameters = getParameters(null, {
      conditions: [selected, { field: 'name', values: { $lk: '%cpu%' } }]
    });

    expect(parameters.get('name[lk]')).toBe('cpu');
  });

  it('sends no name[lk] without a typed text', () => {
    expect(
      getParameters(null, { conditions: [selected] }).has('name[lk]')
    ).toBe(false);
    expect(getParameters(null).has('name[lk]')).toBe(false);
  });

  it('leaves the edited template out, and nothing on creation', () => {
    expect(getParameters(7).get('exclude_template_id')).toBe('7');
    expect(getParameters(null).has('exclude_template_id')).toBe(false);
  });
});
