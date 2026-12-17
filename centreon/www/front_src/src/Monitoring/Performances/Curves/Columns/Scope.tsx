import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Curve } from '../models';
import { labelAllServices } from '../translatedLabels';

const Scope = ({
  renderEllipsisTypography,
  row
}: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const { service } = row as unknown as Curve;

  const scope = service
    ? `${service.hostName} / ${service.serviceName}`
    : t(labelAllServices);

  return renderEllipsisTypography?.({ formattedString: scope }) ?? null;
};

export default Scope;
