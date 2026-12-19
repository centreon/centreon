import { isEmpty, isNil } from 'ramda';

export interface FieldErrors {
  // The messages of the lines that name a field of the form, by field.
  fields: Record<string, string>;
  // The lines that name no field of the form, joined back.
  rest: string | null;
}

// `geo_coords` → `geoCoords`, as the form names its fields.
const toFieldName = (propertyPath: string): string =>
  propertyPath.replace(/_([a-z0-9])/g, (_, letter: string) =>
    letter.toUpperCase()
  );

const violationLine = /^\[([^\]]+)\]\s*(.*)$/;

/**
 * Splits a refused write's message into the errors the form can show on its
 * fields and the rest. API Platform reports each violation on a line of its
 * own, as `[property_path] message`.
 */
export const getFieldErrors = (
  message: string,
  fieldNames: Array<string>
): FieldErrors => {
  const lines = message
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => !isEmpty(line));

  const { fields, rest } = lines.reduce<{
    fields: Record<string, string>;
    rest: Array<string>;
  }>(
    (accumulator, line) => {
      const [, propertyPath, violation] = line.match(violationLine) ?? [];
      const fieldName = isNil(propertyPath) ? null : toFieldName(propertyPath);

      if (isNil(fieldName) || !fieldNames.includes(fieldName)) {
        return { ...accumulator, rest: [...accumulator.rest, line] };
      }

      // A field refused twice shows both reasons.
      const previous = accumulator.fields[fieldName];

      return {
        ...accumulator,
        fields: {
          ...accumulator.fields,
          [fieldName]: previous ? `${previous}\n${violation}` : violation
        }
      };
    },
    { fields: {}, rest: [] }
  );

  return {
    fields,
    rest: isEmpty(rest) ? null : rest.join('\n')
  };
};
