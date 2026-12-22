import { SelectField } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';

import { useReportLinks } from '../hooks/useReportLinks';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { ReportType } from '../models';
import { reportTypeLabels, reportTypes } from '../reportTypes';
import { labelResourceType } from '../translatedLabels';

// What to report on, among the types the user may open. Each has its own
// address: picking one opens it, over the same period.
const ReportTypeSelector = ({ type }: { type: ReportType }): ReactElement => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { getId, period } = useReportSearchParams();
  const { getLink } = useReportLinks(period);

  // a host is picked both to report on it and on one of its services
  const hostId = getId('host');
  const getTypeLink = (target: ReportType): string | null =>
    getLink(
      target,
      hostId !== null && (target === 'host' || target === 'service')
        ? { host: hostId }
        : {}
    );

  const select = (event: { target: { value: unknown } }): void => {
    const link = getTypeLink(event.target.value as ReportType);
    if (link !== null) {
      navigate(link);
    }
  };

  return (
    // the label is longer than most of the types
    <div className="w-40">
      <SelectField
        ariaLabel={t(labelResourceType)}
        dataTestId={labelResourceType}
        fullWidth
        label={t(labelResourceType)}
        onChange={select}
        options={reportTypes
          .filter((target) => getTypeLink(target) !== null)
          .map((target) => ({ id: target, name: t(reportTypeLabels[target]) }))}
        selectedOptionId={type}
      />
    </div>
  );
};

export default ReportTypeSelector;
