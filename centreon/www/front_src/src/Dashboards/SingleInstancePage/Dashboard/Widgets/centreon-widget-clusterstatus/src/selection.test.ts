import { getSelectedHostGroupIds } from './selection';

describe('getSelectedHostGroupIds', () => {
  it('keeps the ids of the selected host groups once, in their order', () => {
    expect(
      getSelectedHostGroupIds([
        {
          resources: [
            { id: 4, name: 'Linux' },
            { id: 2, name: 'Web' }
          ],
          resourceType: 'host-group'
        },
        {
          resources: [{ id: 4, name: 'Linux' }],
          resourceType: 'host-group'
        }
      ])
    ).toEqual([4, 2]);
  });

  it('ignores other resource types and regex selections', () => {
    expect(
      getSelectedHostGroupIds([
        { resources: [{ id: 7, name: 'web-01' }], resourceType: 'host' },
        { resources: 'Linux.*', resourceType: 'host-group' }
      ])
    ).toEqual([]);
  });

  it('selects nothing without resources', () => {
    expect(getSelectedHostGroupIds()).toEqual([]);
  });
});
