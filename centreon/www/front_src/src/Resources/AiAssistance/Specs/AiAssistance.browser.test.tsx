import AnalyzeResources from './AiAssistance.AnalyzeResources';
import MarkdownContent from './AiAssistance.MarkdownContent';
import ToolbarWidths from './AiAssistance.ToolbarWidths';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AnalyzeResources();
  MarkdownContent();
  ToolbarWidths();
});
