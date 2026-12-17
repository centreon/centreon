import AnalyzeResources from './AiAssistance.AnalyzeResources';
import DetailsActions from './AiAssistance.DetailsActions';
import MarkdownContent from './AiAssistance.MarkdownContent';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AnalyzeResources();
  MarkdownContent();
  DetailsActions();
});
