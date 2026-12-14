import type { ResponseError } from '@centreon/ui';

// What the server answers a save whose value is taken, such as a name.
export const conflictStatus = 409;

// A save the server refused as a conflict, on a page that reports it on a
// field of the form.
export const isConflict = ({
  conflictField,
  response
}: {
  conflictField?: string;
  response: unknown;
}): boolean => {
  const { isError, statusCode } = (response ?? {}) as Partial<ResponseError>;

  return !!conflictField && !!isError && statusCode === conflictStatus;
};
