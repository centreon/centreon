import { platformFeaturesAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { array, type ObjectSchema, object, string } from 'yup';

import {
  labelAlias,
  labelMustBeAtMostCharacters,
  labelName,
  labelRequired
} from '../../ConfigurationBase/translatedLabels';
import {
  labelComments,
  labelInvalidCoordinateFormat
} from '../translatedLabels';

// As the API: name and alias trimmed, then at most 200 characters.
export const nameMaxLength = 200;
export const commentMaxLength = 65535;

// `latitude,longitude`, as on Host Groups.
export const geoCoordsPattern =
  /^[-+]?([1-8]?\d(\.\d+)?|90(\.0+)?),\s*[-+]?(180(\.0+)?|((1[0-7]\d)|([1-9]?\d))(\.\d+)?)$/;

interface UseValidationSchemaState {
  validationSchema: ObjectSchema<object>;
}

const useValidationSchema = (): UseValidationSchemaState => {
  const { t } = useTranslation();

  const isCloudPlatform = !!useAtomValue(platformFeaturesAtom)?.isCloudPlatform;

  const validationSchema = useMemo(() => {
    const maxLength = (label: string, max: number) =>
      t(labelMustBeAtMostCharacters, { label: t(label), max });

    return object({
      alias: string()
        .trim()
        .required(t(labelRequired))
        .max(nameMaxLength, maxLength(labelAlias, nameMaxLength)),
      comment: string().max(
        commentMaxLength,
        maxLength(labelComments, commentMaxLength)
      ),
      geoCoords: string()
        .trim()
        .matches(geoCoordsPattern, {
          excludeEmptyString: true,
          message: t(labelInvalidCoordinateFormat)
        }),
      name: string()
        .trim()
        .required(t(labelRequired))
        .max(nameMaxLength, maxLength(labelName, nameMaxLength)),
      // The rules give access to the group on Cloud: one at least.
      resourceAccessRules: isCloudPlatform
        ? array().min(1, t(labelRequired))
        : array()
    });
  }, [t, isCloudPlatform]);

  return { validationSchema };
};

export default useValidationSchema;
