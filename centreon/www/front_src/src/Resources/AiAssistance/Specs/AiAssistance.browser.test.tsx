import AnalyzeResources from './AiAssistance.AnalyzeResources';
import DetailsActions from './AiAssistance.DetailsActions';
import MarkdownContent from './AiAssistance.MarkdownContent';
import ToolbarWidths from './AiAssistance.ToolbarWidths';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AnalyzeResources();
  MarkdownContent();
  ToolbarWidths();
  DetailsActions();
});
