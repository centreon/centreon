import { getErrorCode, toFieldMessage } from './errors';

const refusal = (additionalInformation: unknown) => ({
  additionalInformation,
  isError: true,
  message: 'Refused',
  statusCode: 409
});

describe('getErrorCode', () => {
  it('reads the code of a refusal', () => {
    expect(getErrorCode(refusal({ code: 40_901, message: 'Taken' }))).toBe(
      40_901
    );
  });

  it('reads none from a body without a code', () => {
    expect(getErrorCode(refusal({ message: 'Refused' }))).toBeNull();
  });

  it('reads none from a body it cannot read', () => {
    expect(getErrorCode(refusal('<html>Conflict</html>'))).toBeNull();
    expect(getErrorCode(refusal(undefined))).toBeNull();
  });
});

describe('toFieldMessage', () => {
  it('takes off the field a validation error starts with, and the line end', () => {
    expect(
      toFieldMessage(
        '[name] A directory named "brand" already exists on disk.\n'
      )
    ).toBe('A directory named "brand" already exists on disk.');
  });

  it('keeps a message without a field as it is', () => {
    expect(toFieldMessage('The folder is in use.')).toBe(
      'The folder is in use.'
    );
  });
});
