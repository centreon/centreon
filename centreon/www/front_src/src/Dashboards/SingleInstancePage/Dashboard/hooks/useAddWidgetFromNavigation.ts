import { useSnackbar } from '@centreon/ui';
import { federatedWidgetsAtom } from '@centreon/ui-context';

import { useAtomValue, useSetAtom } from 'jotai';
import { toPairs } from 'ramda';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import { federatedWidgetsPropertiesAtom } from '../../../../federatedModules/atoms';
import type { FederatedWidgetProperties } from '../../../../federatedModules/models';
import type { Dashboard } from '../../../api/models';
import { useDashboardUserPermissions } from '../../../components/DashboardLibrary/DashboardUserPermissions/useDashboardUserPermissions';
import { getDefaultValues } from '../AddEditWidget/WidgetProperties/useWidgetSelection';
import {
  addPanelDerivedAtom,
  hasEditPermissionAtom,
  isEditingAtom
} from '../atoms';
import type { PanelConfiguration, WidgetOptions } from '../models';
import {
  labelWidgetAddedSaveToKeep,
  labelWidgetNotAddedNoEditRight,
  labelWidgetNotAddedUnavailable
} from '../translatedLabels';
import { peekWidgetToAdd, takeWidgetToAdd } from '../widgetFromNavigation';

/**
 * The options a widget starts with when added from the "Add a widget" panel; the handed-over options are laid over
 * them, so that the widget is complete even if the other page sets only some.
 */
export const getDefaultOptions = (
  properties: FederatedWidgetProperties
): WidgetOptions => ({
  ...getDefaultValues(properties.options),
  ...toPairs(properties.categories || {}).reduce(
    (acc, [, value]) => ({
      ...acc,
      // a category lists its options, or groups them under elements
      ...getDefaultValues(
        ('elements' in value
          ? (value as { elements: unknown }).elements
          : value) as Parameters<typeof getDefaultValues>[0]
      )
    }),
    {}
  )
});

/**
 * Adds the widget another page handed over for this dashboard (see widgetFromNavigation), once the dashboard is loaded
 * and in edit mode, as if the user had added it: nothing is saved until they save the dashboard. Runs once per mount.
 * Side effects: takes the request out of session storage, adds a panel, and tells the user through a snackbar whether
 * the widget was added, or why not (no edit right, widget type not installed).
 */
const useAddWidgetFromNavigation = (dashboard?: Dashboard): void => {
  const { t } = useTranslation();
  const { showSuccessMessage, showWarningMessage } = useSnackbar();
  const { hasEditPermission } = useDashboardUserPermissions();

  const federatedWidgets = useAtomValue(federatedWidgetsAtom);
  const widgetsProperties = useAtomValue(federatedWidgetsPropertiesAtom);
  const isEditing = useAtomValue(isEditingAtom);
  // set for this dashboard once it is loaded: only then is the edit mode its own, not a previous dashboard's
  const isEditable = useAtomValue(hasEditPermissionAtom);
  const addPanel = useSetAtom(addPanelDerivedAtom);
  const isHandled = useRef(false);

  useEffect(() => {
    // federatedWidgets also holds the internal widgets, once they are loaded
    if (isHandled.current || !dashboard || !federatedWidgets) {
      return;
    }

    if (!hasEditPermission(dashboard)) {
      isHandled.current = true;
      if (takeWidgetToAdd(Number(dashboard.id))) {
        showWarningMessage(t(labelWidgetNotAddedNoEditRight));
      }

      return;
    }

    if (!isEditing || !isEditable) {
      return;
    }
    const waiting = peekWidgetToAdd(Number(dashboard.id));
    if (!waiting) {
      isHandled.current = true;
      // drops a request too old, or that cannot be read
      takeWidgetToAdd(Number(dashboard.id));

      return;
    }

    const federatedWidget = federatedWidgets.find(
      ({ moduleName }) => moduleName === waiting.moduleName
    );
    const properties = widgetsProperties.find(
      ({ moduleName }) => moduleName === waiting.moduleName
    );
    // the properties of the widgets are loaded apart from the widgets: the widget waits for its own
    if (federatedWidget && !properties) {
      return;
    }

    isHandled.current = true;
    const widgetToAdd = takeWidgetToAdd(Number(dashboard.id));
    if (!widgetToAdd) {
      return;
    }
    if (!federatedWidget || !properties) {
      showWarningMessage(t(labelWidgetNotAddedUnavailable));

      return;
    }

    addPanel({
      data: widgetToAdd.data,
      moduleName: widgetToAdd.moduleName,
      options: { ...getDefaultOptions(properties), ...widgetToAdd.options },
      panelConfiguration: federatedWidget
        .federatedComponentsConfiguration[0] as PanelConfiguration
    });
    showSuccessMessage(t(labelWidgetAddedSaveToKeep));
  }, [dashboard, isEditing, isEditable, federatedWidgets, widgetsProperties]);
};

export default useAddWidgetFromNavigation;
