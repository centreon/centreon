import { ResourceDetails } from '../../Details/models';
import { Resource } from '../../models';
import useExplainResource from '../ExplainResource/useExplainResource';
import { AiResult } from '../models';

// The resource is explained. Resolves to null when the call failed (the
// error snackbar already says why).
const useAnalyzeOrExplain = (): ((
  resources: Array<Resource>
) => Promise<AiResult | null>) => {
  const { explain } = useExplainResource();

  return (resources) =>
    explain(resources[0] as unknown as ResourceDetails).then(
      (explanation) =>
        explanation && {
          content: explanation.explanation,
          model: explanation.model,
          truncated: explanation.truncated ?? false
        }
    );
};

export default useAnalyzeOrExplain;
