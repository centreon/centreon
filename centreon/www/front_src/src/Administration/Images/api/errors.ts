import type { ResponseError } from '@centreon/ui';

import { apiErrorDecoder } from './decoders';

// Conflict codes of a taken name (MediaConflictEnum): only these go to the
// name field.
export const imageNameTakenCode = 40901;
export const folderNameTakenCode = 40902;

// What the checks below read of a failed request.
type Refusal = Pick<ResponseError, 'additionalInformation' | 'statusCode'>;

// The refusal in the body, when it reads as one: a web server in front may
// answer in HTML.
const readRefusal = ({
  additionalInformation
}: Pick<Refusal, 'additionalInformation'>): {
  code?: number;
  message: string;
} | null => {
  const decoded = apiErrorDecoder.decode(additionalInformation);

  return decoded.isOk() ? decoded.value : null;
};

// The code of a refusal, when its body names one.
export const getErrorCode = (
  error: Pick<Refusal, 'additionalInformation'>
): number | null => readRefusal(error)?.code ?? null;

// The message of a refusal, when its body has one.
export const getErrorMessage = (
  error: Pick<Refusal, 'additionalInformation'>
): string | null => readRefusal(error)?.message ?? null;

interface NameTakenParameters {
  code: typeof imageNameTakenCode | typeof folderNameTakenCode;
  error: Refusal;
}

// A 409 naming that conflict code: another conflict, as a path-named image,
// is not a name taken.
export const isNameTaken = ({ code, error }: NameTakenParameters): boolean =>
  error.statusCode === 409 && getErrorCode(error) === code;

// A message of the API told on a field: without the `[field] ` its
// validation errors start with.
export const toFieldMessage = (message: string): string =>
  message.replace(/^\[[^\]]+\]\s*/, '').trim();
