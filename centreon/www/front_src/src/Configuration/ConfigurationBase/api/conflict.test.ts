import { conflictStatus, isConflict } from './conflict';

const refused = (statusCode: number) => ({
  isError: true,
  message: 'refused',
  statusCode
});

describe('isConflict', () => {
  it('reads a conflict on a page that names its conflict field', () => {
    expect(
      isConflict({ conflictField: 'name', response: refused(conflictStatus) })
    ).toBe(true);
  });

  it('leaves any other refusal to the default error handling', () => {
    expect(isConflict({ conflictField: 'name', response: refused(400) })).toBe(
      false
    );
    expect(isConflict({ conflictField: 'name', response: refused(500) })).toBe(
      false
    );
  });

  it('leaves a conflict to the default error handling on a page without a conflict field', () => {
    expect(isConflict({ response: refused(conflictStatus) })).toBe(false);
  });

  it('does not read a success as a conflict', () => {
    expect(isConflict({ conflictField: 'name', response: undefined })).toBe(
      false
    );
    expect(
      isConflict({ conflictField: 'name', response: { id: 1, name: 'cpu' } })
    ).toBe(false);
  });
});
