import {
  folderNameTakenCode,
  getErrorCode,
  getErrorMessage,
  imageNameTakenCode,
  isNameTaken,
  toFieldMessage
} from './errors';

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

describe('getErrorMessage', () => {
  it('reads the message of a refusal, or none from a body it cannot read', () => {
    expect(getErrorMessage(refusal({ code: 40_901, message: 'Taken' }))).toBe(
      'Taken'
    );
    expect(getErrorMessage(refusal('<html>Conflict</html>'))).toBeNull();
  });
});

describe('isNameTaken', () => {
  it('reads a conflict naming the code as a name taken', () => {
    expect(
      isNameTaken({
        code: imageNameTakenCode,
        error: refusal({ code: imageNameTakenCode, message: 'Taken' })
      })
    ).toBe(true);
  });

  it('reads another conflict, or the code of the other name, as not one', () => {
    expect(
      isNameTaken({
        code: imageNameTakenCode,
        error: refusal({ code: 40_903, message: 'Path-named image' })
      })
    ).toBe(false);
    expect(
      isNameTaken({
        code: imageNameTakenCode,
        error: refusal({ code: folderNameTakenCode, message: 'Taken' })
      })
    ).toBe(false);
  });

  it('reads the code outside of a conflict as not one', () => {
    expect(
      isNameTaken({
        code: folderNameTakenCode,
        error: {
          ...refusal({ code: folderNameTakenCode, message: 'Taken' }),
          statusCode: 400
        }
      })
    ).toBe(false);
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
