import { useAtom } from 'jotai';
import { isEmpty, isNil, omit } from 'ramda';
import { useCallback, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { dashboardPropertiesDraftAtom } from '../atoms';
import type { DashboardProperties } from '../models';
import {
  labelDescription,
  labelMustBeAtLeast,
  labelMustBeMost,
  labelName,
  labelRequired
} from '../translatedLabels';
import { routerParams } from './useDashboardDetails';

// The limits of the dashboard creation form.
const nameMinLength = 3;
const nameMaxLength = 50;
const descriptionMaxLength = 180;

interface ChangeProperty {
  property: keyof DashboardProperties;
  savedValue: string;
  value: string;
}

interface UseDashboardPropertiesDraftState {
  changeProperty: (change: ChangeProperty) => void;
  clearDraft: () => void;
  // Only the properties that differ from the saved ones.
  draft: Partial<DashboardProperties>;
  errors: Partial<DashboardProperties>;
  isDirty: boolean;
  isValid: boolean;
}

// The name and description typed in the header, until the dashboard is saved.
const useDashboardPropertiesDraft = (): UseDashboardPropertiesDraftState => {
  const { t } = useTranslation();
  const { dashboardId } = routerParams.useParams();

  const [storedDraft, setStoredDraft] = useAtom(dashboardPropertiesDraftAtom);

  const draft = useMemo(
    () =>
      storedDraft && storedDraft.dashboardId === dashboardId
        ? storedDraft.properties
        : {},
    [storedDraft, dashboardId]
  );

  const changeProperty = useCallback(
    ({ property, savedValue, value }: ChangeProperty): void =>
      setStoredDraft((current) => {
        const properties =
          current && current.dashboardId === dashboardId
            ? current.properties
            : {};

        return {
          dashboardId,
          properties:
            value === savedValue
              ? omit([property], properties)
              : { ...properties, [property]: value }
        };
      }),
    [dashboardId]
  );

  // Another dashboard may have been opened in the meantime: keep its draft.
  const clearDraft = useCallback(
    (): void =>
      setStoredDraft((current) =>
        current?.dashboardId === dashboardId ? null : current
      ),
    [dashboardId]
  );

  const getNameError = (): string | undefined => {
    if (isNil(draft.name)) {
      return undefined;
    }

    const { length } = draft.name.trim();
    const label = t(labelName);

    if (length === 0) {
      return t(labelRequired);
    }
    if (length < nameMinLength) {
      return t(labelMustBeAtLeast, { label, min: nameMinLength });
    }

    return length > nameMaxLength
      ? t(labelMustBeMost, { label, max: nameMaxLength })
      : undefined;
  };

  const errors = {
    description:
      (draft.description || '').trim().length > descriptionMaxLength
        ? t(labelMustBeMost, {
            label: t(labelDescription),
            max: descriptionMaxLength
          })
        : undefined,
    name: getNameError()
  };

  return {
    changeProperty,
    clearDraft,
    draft,
    errors,
    isDirty: !isEmpty(draft),
    isValid: isNil(errors.name) && isNil(errors.description)
  };
};

export default useDashboardPropertiesDraft;
