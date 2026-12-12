/** Các tab kết quả ở cột phải của Trợ lý kịch bản. */
export type OutputTabId = 'outline' | 'strategy' | 'script'

/** Nhãn tab: `t.scriptAssistant.output.tabs[id]`. Lời chào & tóm tắt mẫu: `t.scriptAssistant.greeting / sampleSummary`. */
export const outputTabs: OutputTabId[] = ['outline', 'strategy', 'script']
