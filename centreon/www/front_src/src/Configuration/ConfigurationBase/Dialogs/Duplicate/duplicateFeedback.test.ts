import {
  type DuplicateResponse,
  getDuplicateFeedback
} from './duplicateFeedback';

const items = [
  { id: 1, name: 'cpu' },
  { id: 2, name: 'memory' }
];

const labels = {
  failedAll: 'Failed to duplicate the curves',
  failedSome: 'Failed to duplicate',
  notCopied: (count: number) => `${count} could not be duplicated`,
  success: 'Curves duplicated'
};

const getFeedback = (response: DuplicateResponse) =>
  getDuplicateFeedback({ items, labels, response });

describe('getDuplicateFeedback', () => {
  it('reports a success when every copy is made', () => {
    expect(getFeedback({ member: [{ source_id: 1, status: 204 }] })).toEqual({
      message: 'Curves duplicated',
      severity: 'success'
    });
    expect(getFeedback({})).toEqual({
      message: 'Curves duplicated',
      severity: 'success'
    });
  });

  it('names the resources the legacy results point to', () => {
    expect(
      getFeedback({
        results: [
          { href: '/configuration/hosts/1', status: 204 },
          { href: '/configuration/hosts/2', status: 404 }
        ]
      })
    ).toEqual({ message: 'Failed to duplicate: memory', severity: 'warning' });
  });

  it('names the resources the members point to, with their reason', () => {
    expect(
      getFeedback({
        member: [
          { message: 'Curve duplicated', status: 204 },
          {
            message: 'The copies would have a name too long',
            source_id: 2,
            status: 422
          }
        ]
      })
    ).toEqual({
      message:
        'Failed to duplicate: memory (The copies would have a name too long)',
      severity: 'warning'
    });
  });

  it('counts the resources not copied that the members do not name', () => {
    expect(
      getFeedback({
        member: [
          { message: 'Command duplicated successfully', status: 204 },
          { message: 'Command with ID 2 not found', status: 404 },
          { message: 'Command with ID 3 not found', status: 404 }
        ]
      })
    ).toEqual({
      message:
        '2 could not be duplicated: Command with ID 2 not found, Command with ID 3 not found',
      severity: 'warning'
    });
  });

  it('names what it can and counts the rest', () => {
    expect(
      getFeedback({
        member: [
          { status: 204 },
          { source_id: 1, status: 404 },
          { source_id: 99, status: 404 }
        ]
      })
    ).toEqual({
      message: 'Failed to duplicate: cpu. 1 could not be duplicated',
      severity: 'warning'
    });
  });

  it('reports a failure with its reasons when no copy is made', () => {
    expect(
      getFeedback({
        member: [
          { message: 'Name too long', source_id: 1, status: 422 },
          { message: 'Name too long', source_id: 2, status: 422 }
        ]
      })
    ).toEqual({
      message: 'Failed to duplicate the curves: Name too long',
      severity: 'error'
    });
  });
});
