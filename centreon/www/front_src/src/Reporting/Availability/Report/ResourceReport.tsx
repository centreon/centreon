import type { ReactElement, ReactNode } from 'react';

import { getPickerEndpoint } from '../api/endpoints';
import { useReport } from '../hooks/useReport';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { Report, ReportType } from '../models';
import { reportTypeLabels } from '../reportTypes';
import AllowedReport from './AllowedReport';
import ReportLayout from './ReportLayout';
import ResourcePicker from './ResourcePicker';

interface Props {
  children: (report: Report, endpoint: string) => ReactNode;
  // the resources to pick from, each with its report below
  collectionEndpoint: string;
  details?: (report: Report) => ReactNode;
  type: ReportType;
}

const PickedReport = ({
  children,
  collectionEndpoint,
  details,
  type
}: Props): ReactElement => {
  const { getId, period, setIds } = useReportSearchParams();
  const id = getId(type);
  const endpoint = id === null ? null : `${collectionEndpoint}/${id}`;
  const report = useReport({ endpoint, period });

  return (
    <ReportLayout
      details={details}
      endpoint={endpoint}
      period={period}
      pickers={
        <ResourcePicker
          getEndpoint={getPickerEndpoint(collectionEndpoint)}
          id={id}
          label={reportTypeLabels[type]}
          pick={(resource) =>
            // no longer the host opened from the group
            setIds({ hostGroup: null, [type]: resource?.id ?? null })
          }
          queryKey={`availability-${type}-picker`}
          resource={report.data}
        />
      }
      report={report}
      type={type}
    >
      {(data) => endpoint !== null && children(data, endpoint)}
    </ReportLayout>
  );
};

// The report of a resource picked by its name alone: a host or a group.
const ResourceReport = (props: Props): ReactElement => (
  <AllowedReport type={props.type}>
    <PickedReport {...props} />
  </AllowedReport>
);

export default ResourceReport;
