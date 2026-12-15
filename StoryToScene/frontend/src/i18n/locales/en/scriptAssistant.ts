import type { Messages } from '@/i18n'

export const scriptAssistant: Messages['scriptAssistant'] = {
  connecting: 'Connecting',
  connected: 'Connected',
  start: 'Start',
  greeting: "Hi! I'm the StoryToScene smart assistant. Would you like me to start creating a script for you?",
  sampleSummary: 'Sample summary: the main characters, setting and key events of the imported chapters.',
  composerLabel: 'Message the script assistant',
  composerPlaceholder: 'Type a request for the assistant…',
  send: 'Send',
  chatLabel: 'Chat with the assistant',
  memory: {
    menu: 'AI memory settings',
    reconnect: 'Reconnect',
    clearMessages: 'Clear message memory',
    clearSummary: 'Clear summary memory',
    clearAll: 'Clear all memory',
    connectingEllipsis: 'Connecting…',
    reconnecting: 'Reconnecting the assistant…',
    reconnected: 'Assistant reconnected',
    summaryEmpty: 'Summary memory is empty',
    noMessages: 'No messages to clear yet',
    empty: 'Memory is empty',
    confirm: {
      clearMessages: {
        title: 'Clear message memory?',
        description: 'All chat history with the assistant in this project will be deleted. Summary memory is kept.',
        confirmLabel: 'Clear messages',
        success: 'Message memory cleared',
      },
      clearSummary: {
        title: 'Clear summary memory?',
        description: 'The assistant will forget the story summary it has memorized. Message history is kept.',
        confirmLabel: 'Clear summary',
        success: 'Summary memory cleared',
      },
      clearAll: {
        title: 'Clear all memory?',
        description: "This deletes both the message history and the assistant's summary memory for this project. This can't be undone.",
        confirmLabel: 'Clear all',
        success: 'All memory cleared',
      },
    },
  },
  output: {
    label: 'Results',
    tabsLabel: 'Result content',
    tabs: { outline: 'Story outline', strategy: 'Adaptation strategy', script: 'Script' },
    nothingToEdit: 'Nothing to edit yet',
    edit: 'Edit',
    empty: 'No content yet',
  },
}
