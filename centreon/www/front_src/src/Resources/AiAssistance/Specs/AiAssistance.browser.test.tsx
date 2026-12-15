import AnalyzeResources from './AiAssistance.AnalyzeResources';
import AskAiFilter from './AiAssistance.AskAiFilter';
import MarkdownContent from './AiAssistance.MarkdownContent';
import SummarizeIncident from './AiAssistance.SummarizeIncident';
import ToolbarWidths from './AiAssistance.ToolbarWidths';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AskAiFilter();
  SummarizeIncident();
  AnalyzeResources();
  MarkdownContent();
  ToolbarWidths();
});
