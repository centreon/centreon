import type { ResponseError } from '@centreon/ui';

import { apiErrorDecoder } from './decoders';

// The `code` the API gives the 409 conflicts that are a name already taken,
// as its MediaConflictEnum names them: only those are told on the name
// field. The other conflicts (an image stored under a path, a folder sharing
// its directory, a file or a directory gone from the disk) show the API's
// message.
export const imageNameTakenCode = 40901;
export const folderNameTakenCode = 40902;

// The code of a refusal, when its body names one.
export const getErrorCode = (error: ResponseError): number | null => {
  const decoded = apiErrorDecoder.decode(error.additionalInformation);

  return decoded.isOk() ? (decoded.value.code ?? null) : null;
};

export const isNameTaken = (
  error: ResponseError,
  code: typeof imageNameTakenCode | typeof folderNameTakenCode
): boolean => error.statusCode === 409 && getErrorCode(error) === code;

// A message of the API told on a field: without the `[field] ` its
// validation errors start with.
export const toFieldMessage = (message: string): string =>
  message.replace(/^\[[^\]]+\]\s*/, '').trim();
