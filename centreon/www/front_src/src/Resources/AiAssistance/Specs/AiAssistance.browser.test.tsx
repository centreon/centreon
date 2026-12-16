import AnalyzeResources from './AiAssistance.AnalyzeResources';
import AskAiFilter from './AiAssistance.AskAiFilter';
import DetailsActions from './AiAssistance.DetailsActions';
import MarkdownContent from './AiAssistance.MarkdownContent';
import ToolbarWidths from './AiAssistance.ToolbarWidths';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AskAiFilter();
  AnalyzeResources();
  MarkdownContent();
  ToolbarWidths();
  DetailsActions();
});
