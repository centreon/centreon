import {
  graphTemplateFormDecoder,
  graphTemplatesListDecoder
} from './decoders';

describe('graphTemplateFormDecoder', () => {
  it('opens a template whose unset values the API left out', async () => {
    const values = await graphTemplateFormDecoder.decodeToPromise({
      base: 1000,
      id: 1,
      is_default: true,
      name: 'Default_Performance'
    });

    expect(values).toEqual({
      base: 1000,
      comment: '',
      id: 1,
      isDefault: true,
      minimumValue: '',
      name: 'Default_Performance',
      usage: null,
      wasDefault: true
    });
  });

  it('keeps a minimum value of zero', async () => {
    const values = await graphTemplateFormDecoder.decodeToPromise({
      base: 1024,
      comment: 'Disks',
      id: 2,
      is_default: false,
      minimum_value: 0,
      name: 'Storage',
      usage: { commands: 0, meta_services: 1, services: 12 }
    });

    expect(values).toMatchObject({
      comment: 'Disks',
      minimumValue: '0',
      usage: { commands: 0, metaServices: 1, services: 12 },
      wasDefault: false
    });
  });
});

describe('graphTemplatesListDecoder', () => {
  it('reads the templates and what uses them', async () => {
    const listing = await graphTemplatesListDecoder.decodeToPromise({
      member: [
        {
          base: 1024,
          id: 2,
          is_default: false,
          minimum_value: -40.5,
          name: 'Storage',
          usage: { commands: 3, meta_services: 0, services: 12 }
        }
      ],
      totalItems: 1
    });

    expect(listing.result).toEqual([
      {
        base: 1024,
        comment: null,
        id: 2,
        isDefault: false,
        minimumValue: -40.5,
        name: 'Storage',
        usage: { commands: 3, metaServices: 0, services: 12 }
      }
    ]);
  });
});
