// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import {
  DashboardForm,
  DashboardFormLabels,
  DashboardResource,
  Modal
} from '@centreon/ui/components';

import { equals } from 'ramda';
import { ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelGlobalRefreshInterval,
  labelManualRefreshOnly,
  labelSettings
} from '../../../SingleInstancePage/Dashboard/translatedLabels';
import {
  labelCancel,
  labelCreate,
  labelCreateDashboard,
  labelDashboardCreated,
  labelDashboardUpdated,
  labelDescription,
  labelFailedToCreateDashboard,
  labelFailedToUpdateDashboard,
  labelName,
  labelUpdate,
  labelUpdateDashboard
} from '../../../translatedLabels';
import { useDashboardConfig } from './useDashboardConfig';

interface Props {
  showRefreshIntervalFields?: boolean;
}

const DashboardConfigModal = ({
  showRefreshIntervalFields
}: Props): ReactElement => {
  const { isDialogOpen, closeDialog, dashboard, submit, variant } =
    useDashboardConfig();

  const { t } = useTranslation();

  // On the page of a dashboard, its name and description are edited in the
  // header.
  const isSettings = !!showRefreshIntervalFields && equals(variant, 'update');

  const labels = useMemo(
    (): {
      form: DashboardFormLabels;
      modalTitle: { create: string; update: string };
      status: {
        create: { error: string; success: string };
        update: { error: string; success: string };
      };
    } => ({
      form: {
        actions: {
          cancel: t(labelCancel),
          submit: {
            create: t(labelCreate),
            update: t(labelUpdate)
          }
        },
        entity: {
          description: t(labelDescription),
          globalRefreshInterval: {
            global: t(labelGlobalRefreshInterval),
            manual: t(labelManualRefreshOnly)
          },
          name: t(labelName)
        }
      },
      modalTitle: {
        create: t(labelCreateDashboard),
        update: t(labelUpdateDashboard)
      },
      status: {
        create: {
          error: t(labelFailedToCreateDashboard),
          success: t(labelDashboardCreated)
        },
        update: {
          error: t(labelFailedToUpdateDashboard),
          success: t(labelDashboardUpdated)
        }
      }
    }),
    []
  );

  return (
    <Modal
      closeAfterTransition={false}
      onClose={closeDialog}
      open={isDialogOpen}
    >
      <Modal.Header>
        {isSettings ? t(labelSettings) : labels.modalTitle[variant]}
      </Modal.Header>
      <Modal.Body>
        <DashboardForm
          hidePropertiesFields={isSettings}
          labels={labels.form}
          onCancel={closeDialog}
          onSubmit={submit}
          resource={(dashboard as DashboardResource) ?? undefined}
          showRefreshIntervalFields={isSettings}
          variant={variant}
        />
      </Modal.Body>
    </Modal>
  );
};

export { DashboardConfigModal };
