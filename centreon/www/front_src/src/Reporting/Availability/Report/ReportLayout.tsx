import { PageHeader, PageLayout } from '@centreon/ui/components';

import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import PeriodSelector from '../Period/PeriodSelector';

interface Props {
  children: ReactNode;
  // the actions on the report shown, such as its export
  actions?: ReactNode;
  pickers: ReactNode;
  // the time zone the platform counts days in, once a report named it
  platformTimezone?: string;
  title: string;
}

// A page of Reporting > Availability: what to report on and over which
// period, then the report.
const ReportLayout = ({
  actions,
  children,
  pickers,
  platformTimezone,
  title
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title title={t(title)} />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      {/* a report is longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="flex min-w-0 flex-col gap-4 pt-4 pb-4">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-wrap items-end gap-4">
              {pickers}
              <PeriodSelector platformTimezone={platformTimezone} />
            </div>
            {actions}
          </div>
          {children}
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default ReportLayout;
