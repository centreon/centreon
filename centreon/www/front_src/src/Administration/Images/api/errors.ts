import type { ResponseError } from '@centreon/ui';

import { apiErrorDecoder } from './decoders';

// Conflict codes of a taken name (MediaConflictEnum): only these go to the
// name field.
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
